<?php

declare(strict_types=1);

namespace Openbalans\Core\Members;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use LogicException;
use Openbalans\Core\Actions\Members\MemberRefusal;
use Openbalans\Core\Actions\Members\Purpose;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Administrations\AcrossAdministrations;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Administrations\OtherAdministration;
use Openbalans\Core\Administrations\WriteAccess;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Models\Membership;

/**
 * The only class that reaches memberships without a current administration (DATA-1), for actions outside one. Every method takes
 * the users or administrations it is about. Inside an administration, only that one can be named, except by of(), which shows
 * a person their own administrations. Every statement runs in AcrossAdministrations, so PostgreSQL lets the rows through (ADR-0020).
 * What a user may do is asked again for every action, see RolePermissions.
 */
final readonly class Access
{
    public function __construct(private CurrentAdministration $administration, private WriteAccess $writes, private AcrossAdministrations $across) {}

    /** @return array<int, Role> the role now, by administration */
    public function of(int $user): array
    {
        $roles = [];

        foreach ($this->read($this->table()->where('user_id', $user)->orderBy('administration_id')) as $membership) {
            if ($membership->isActive()) {
                $roles[$membership->administration_id] = $membership->role;
            }
        }

        return $roles;
    }

    /**
     * Who owns these administrations, with whether that is active or suspended, and how many members they have, for a page of the list of all administrations.
     *
     * @param  list<int>  $administrations
     * @return array<int, array{owners: array<int, bool>, members: int}> only those with members
     */
    public function overview(array $administrations): array
    {
        if ($this->administration->find() !== null) {
            throw new LogicException('The overview only works outside an administration.');
        }

        $rows = fn (): Builder => $this->table()->whereIn('administration_id', $administrations);
        $owners = [];
        $overview = [];

        foreach ($this->read($rows()->where('role', Role::Owner->value)->orderBy('id')) as $owner) {
            $owners[$owner->administration_id][$owner->user_id] = $owner->isActive();
        }

        foreach ($this->across->run(fn () => $rows()->groupBy('administration_id')->selectRaw('administration_id, count(*) as members')->pluck('members', 'administration_id')) as $administration => $members) {
            $overview[(int) $administration] = ['owners' => $owners[$administration] ?? [], 'members' => is_numeric($members) ? (int) $members : 0];
        }

        return $overview;
    }

    /** Without a lock, so it only tells whether it makes sense to go on. Inside an administration, use the model. */
    public function find(int $administration, int $user): ?Membership
    {
        return $this->read($this->rows($administration)->where('user_id', $user), $administration)[0] ?? null;
    }

    /**
     * Locks the administration first, so its members change one at a time and two owners cannot leave together.
     * On PostgreSQL this lock leaves room for log entries of other actions, which refer to the administration.
     */
    public function lock(int $administration, int $user): ?Membership
    {
        $query = $this->rows($administration)->where('user_id', $user)->lockForUpdate();
        Administration::query()->whereKey($administration)->lockForNoKeyUpdate()->first();

        return $this->read($query, $administration)[0] ?? null;
    }

    /**
     * A lock reads the latest rows. Without it, MySQL shows those from before the wait for the administration.
     *
     * @return array<int, bool> who own it, with whether that is active or suspended
     */
    public function owners(int $administration): array
    {
        $owners = [];

        foreach ($this->read($this->rows($administration)->where('role', Role::Owner->value)->orderBy('id')->lockForUpdate(), $administration) as $owner) {
            $owners[$owner->user_id] = $owner->isActive();
        }

        return $owners;
    }

    /** For somebody who is no member yet, so a role or a suspension never changes along the way. */
    public function add(int $administration, int $user, Role $role, ?int $grantedBy): void
    {
        $this->writes->check();

        if ($this->lock($administration, $user) instanceof Membership) {
            throw new Refused(MemberRefusal::ALREADY_MEMBER);
        }

        $this->insert($administration, $user, $role, $grantedBy);
    }

    /** Whatever the membership was before, suspended too. Only for AssignOwner. */
    public function makeOwner(int $administration, int $user): void
    {
        $this->writes->check();

        $this->lock($administration, $user) instanceof Membership
            ? $this->across->runFor($administration, fn (): int => $this->rows($administration)->where('user_id', $user)->update([
                'role' => Role::Owner, 'purpose' => Purpose::Member, 'expires_at' => null, 'suspended_at' => null, 'suspended_by_recovery' => false, 'granted_by' => null, 'updated_at' => Date::now(),
            ]))
            : $this->insert($administration, $user, Role::Owner, null);
    }

    /**
     * In every administration, until an owner there lets them in again. Only for recovery without proof. Locks the administrations
     * in the order of their numbers.
     *
     * @return list<int> the administrations where this person was not suspended yet
     */
    public function suspendAll(int $user): array
    {
        $this->writes->check();

        if ($this->administration->find() !== null) {
            throw new LogicException('Suspending everywhere only works outside an administration.');
        }

        $ofUser = fn (): Builder => $this->table()->where('user_id', $user)->orderBy('administration_id');
        Administration::query()->whereKey(array_column($this->read($ofUser()), 'administration_id'))->orderBy('id')->lockForNoKeyUpdate()->get();
        $active = $this->read($ofUser()->whereNull('suspended_at')->lockForUpdate());
        // By number, so the log and the data agree.
        $this->across->run(fn (): int => $this->table()->whereIn('id', array_column($active, 'id'))
            ->update(['suspended_at' => Date::now(), 'suspended_by_recovery' => true, 'updated_at' => Date::now()]));

        return array_map(fn (Membership $membership): int => $membership->administration_id, $active);
    }

    public function remove(int $administration, int $user): void
    {
        $this->writes->check();
        $this->across->runFor($administration, fn (): int => $this->rows($administration)->where('user_id', $user)->delete());
    }

    private function insert(int $administration, int $user, Role $role, ?int $grantedBy): void
    {
        $this->across->runFor($administration, fn (): bool => $this->table()->insert([
            'administration_id' => $administration, 'user_id' => $user, 'role' => $role, 'purpose' => Purpose::Member, 'granted_by' => $grantedBy,
            'created_at' => Date::now(), 'updated_at' => Date::now(),
        ]));
        Administration::recordMember($administration);
    }

    private function rows(int $administration): Builder
    {
        if (! in_array($this->administration->find(), [null, $administration], true)) {
            throw new OtherAdministration;
        }

        return $this->table()->where('administration_id', $administration);
    }

    private function table(): Builder
    {
        return DB::table('memberships');
    }

    /**
     * @param  int|null  $administration  the only one that the query reads, if so
     * @return list<Membership>
     */
    private function read(Builder $query, ?int $administration = null): array
    {
        return array_values(Membership::hydrate($this->across->runFor($administration, fn (): array => $query->get()->all()))->all());
    }
}

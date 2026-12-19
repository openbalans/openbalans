<?php

declare(strict_types=1);

namespace Openbalans\Platform\Members;

use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Members\MemberOutput;
use Openbalans\Platform\Actions\Members\MemberRefusal;
use Openbalans\Platform\Actions\Members\Purpose;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\Membership;

/** What the permissions and the actions on members share. */
final readonly class Members
{
    public function __construct(private CurrentAdministration $administration) {}

    /** The rule that this combination breaks, as a code of MemberRefusal. With plain values, so it does not need a model. */
    public static function brokenRule(Role $role, Purpose $purpose, bool $hasEndDate): ?string
    {
        return match (true) {
            $purpose === Purpose::Support && $role !== Role::Viewer => MemberRefusal::SUPPORT_ONLY_VIEWS,
            $purpose === Purpose::Support && ! $hasEndDate => MemberRefusal::SUPPORT_NEEDS_END_DATE,
            $role === Role::Owner && $hasEndDate => MemberRefusal::OWNER_HAS_END_DATE,
            default => null,
        };
    }

    public function administration(): int
    {
        return $this->administration->id();
    }

    /** @return list<MemberOutput> */
    public function all(): array
    {
        return array_values(Membership::query()->with('user')->oldest('id')->get()->map($this->describe(...))->all());
    }

    /**
     * Locks the administration first, so its members change one at a time and two owners cannot leave together.
     * On PostgreSQL this lock leaves room for log entries of other actions, which refer to the administration.
     */
    public function lock(int $administration, int $user): ?Membership
    {
        Administration::query()->whereKey($administration)->lockForNoKeyUpdate()->first();

        return $this->administration->run($administration, fn (): ?Membership => Membership::query()->where('user_id', $user)->lockForUpdate()->first());
    }

    /** For an action that changes this member. */
    public function change(int $user): Membership
    {
        return $this->lock($this->administration(), $user) ?? throw new Refused(Refused::NOT_FOUND);
    }

    /** Call it after lock(), before this membership stops being an owner. */
    public function refuseLastOwner(Membership $membership): void
    {
        if ($membership->role !== Role::Owner || ! $membership->isActive()) {
            return;
        }

        // A lock reads the latest rows. Without it, MySQL shows those from before the wait for the administration.
        $other = $this->administration->run($membership->administration_id, fn (): ?Membership => Membership::query()
            ->activeOwners()->whereKeyNot($membership->id)->lockForUpdate()->first());

        if ($other === null) {
            throw new Refused(MemberRefusal::LAST_OWNER);
        }
    }

    public function describe(Membership $membership): MemberOutput
    {
        return new MemberOutput(
            $membership->user_id,
            $membership->user->name,
            $membership->role,
            $membership->purpose,
            $membership->expires_at?->toIso8601ZuluString(),
            $membership->suspended_at !== null,
        );
    }
}

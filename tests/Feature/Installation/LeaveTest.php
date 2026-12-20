<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Members\ChangeRole;
use Openbalans\Platform\Actions\Members\LeaveAdministration;
use Openbalans\Platform\Actions\Members\MemberOutput;
use Openbalans\Platform\Actions\Members\MemberRefusal;
use Openbalans\Platform\Actions\Members\Purpose;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Probes\AccountProbe;
use Openbalans\Platform\Actions\Probes\InstallationReadProbe;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Administrations\OtherAdministration;
use Openbalans\Platform\Members\Access;
use Openbalans\Platform\Models\Membership;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Actions\Probe;
use Tests\Support\Installation\HasInstallation;

pest()->use(HasInstallation::class);

beforeEach(fn () => $this->setUpInstallation());

it('behaves the same through every entry point (ARC-2)', function (): void {
    SameEverywhere::prove(
        LeaveAdministration::class, ['administration' => $this->a->id], new MemberOutput($this->bram->id, 'Bram', Role::Bookkeeper, Purpose::Member, null, false, false),
        requester: new Requester(RequesterKind::User, (string) $this->bram->id),
    );
});

it('ends only the own membership in that administration (DATA-1)', function (): void {
    $this->enroll($this->b, $this->bram, Role::Viewer);
    $this->askOutside($this->bram, LeaveAdministration::class, ['administration' => $this->a->id]);
    $row = $this->securityLog()->sole();

    expect($this->storedRole($this->bram))->toBeNull()
        ->and($this->storedRole($this->bram, $this->b->id))->toBe('viewer')
        ->and(DB::table('memberships')->count())->toBe(4)
        ->and([$row->action, $row->subject_type, $row->subject_id])->toBe(['members.leave', 'user', (string) $this->bram->id])
        ->and(json_decode((string) $row->changes, true))->toBe(['administration' => ['old' => $this->a->id, 'new' => null], 'role' => ['old' => 'bookkeeper', 'new' => null]]);
});

it('keeps the last owner', function (): void {
    $leave = fn () => $this->askOutside($this->anna, LeaveAdministration::class, ['administration' => $this->a->id]);
    $this->enroll($this->b, $this->bram, Role::Owner);

    expect($this->refusal($leave)->refusal)->toBe(MemberRefusal::LAST_OWNER)->and($this->storedRole($this->anna))->toBe('owner');

    $this->ask($this->anna, ChangeRole::class, ['user' => $this->bram->id, 'role' => 'owner']);
    $leave();

    expect($this->storedRole($this->anna))->toBeNull();
});

it('keeps a suspended owner when nobody else owns the administration', function (): void {
    DB::table('memberships')->where('user_id', $this->anna->id)->update(['suspended_at' => '2026-12-19 12:00:00']);

    expect($this->refusal(fn () => $this->askOutside($this->anna, LeaveAdministration::class, ['administration' => $this->a->id]))->refusal)->toBe(MemberRefusal::LAST_OWNER)
        ->and($this->storedRole($this->anna))->toBe('owner');
});

it('locks nothing for somebody who is no member', function (): void {
    DB::enableQueryLog();
    $this->refusal(fn () => $this->askOutside($this->bram, LeaveAdministration::class, ['administration' => $this->b->id]));
    DB::disableQueryLog();

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => preg_match('/administrations["`\\]]|for (no key )?update|updlock/', $query) === 1)->all())->toBe([]);
});

it('answers the same for an administration of others and one that does not exist (DATA-1)', function (): void {
    $answer = fn (int $id): array => (fn (Refused $refused): array => [$refused->refusal, $refused->fields, $refused->getMessage()])(
        $this->refusal(fn () => $this->askOutside($this->bram, LeaveAdministration::class, ['administration' => $id])),
    );

    expect($answer($this->b->id))->toBe($answer(999_999))->and($answer(999_999)[0])->toBe(Refused::NOT_FOUND);
});

it('needs a person on the screen (MCP-3)', function (): void {
    expect($this->refusal(fn () => $this->askOutside($this->bram, LeaveAdministration::class, ['administration' => $this->a->id], EntryPoint::Api))->refusal)->toBe(Refused::NEEDS_CONFIRMATION);
});

it('remembers who gave a role (AUD-1)', function (): void {
    $this->ask($this->anna, ChangeRole::class, ['user' => $this->cas->id, 'role' => 'viewer']);

    expect((int) DB::table('memberships')->where('user_id', $this->cas->id)->value('granted_by'))->toBe($this->anna->id);
});

it('reaches no other administration from inside one (DATA-1)', function (Closure $reach): void {
    $this->grant(...Permission::cases());
    $this->enroll($this->b, $this->bram, Role::Viewer);
    $this->probe(function (Changes $changes) use ($reach): void {
        $changes->of('note', 1);
        $reach(app(Access::class), $this->b->id, $this->bram->id);
    });

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(OtherAdministration::class)
        ->and($this->storedRole($this->bram, $this->b->id))->toBe('viewer');
})->with([
    'lock' => [fn (Access $access, int $administration, int $user): ?Membership => $access->lock($administration, $user)],
    'owners' => [fn (Access $access, int $administration, int $user): array => $access->owners($administration)],
    'find' => [fn (Access $access, int $administration, int $user): ?Membership => $access->find($administration, $user)],
    'add' => [fn (Access $access, int $administration, int $user) => $access->add($administration, $user, Role::Owner, null)],
    'make owner' => [fn (Access $access, int $administration, int $user) => $access->makeOwner($administration, $user)],
    'remove' => [fn (Access $access, int $administration, int $user) => $access->remove($administration, $user)],
]);

it('writes a membership in an action only (ARC-2)', function (Closure $write): void {
    $write = fn () => $write(app(Access::class), $this->a->id, $this->cas->id);
    expect($write)->toThrow(LogicException::class, 'outside an action');

    $this->probe(function (Changes $changes) use ($write): void {
        $changes->of('user', 1);
        $write();
    });
    expect(fn () => $this->askOutside($this->eva, InstallationReadProbe::class, ['id' => 1]))->toThrow(LogicException::class, 'only reads')
        ->and($this->storedRole($this->cas))->toBe('preparer');
})->with([
    'add' => [fn (Access $access, int $administration, int $user) => $access->add($administration, $user, Role::Viewer, null)],
    'make owner' => [fn (Access $access, int $administration, int $user) => $access->makeOwner($administration, $user)],
    'remove' => [fn (Access $access, int $administration, int $user) => $access->remove($administration, $user)],
]);

it('adds nobody who is a member already, so no role or suspension changes', function (): void {
    DB::table('memberships')->where('user_id', $this->cas->id)->update(['suspended_at' => '2026-12-19 12:00:00']);
    $this->probe(fn () => app(Access::class)->add($this->a->id, $this->cas->id, Role::Viewer, null));

    expect($this->refusal(fn () => $this->askOutside($this->cas, AccountProbe::class, ['id' => 1]))->refusal)->toBe(MemberRefusal::ALREADY_MEMBER)
        ->and($this->storedRole($this->cas))->toBe('preparer')
        ->and(DB::table('memberships')->where('user_id', $this->cas->id)->value('suspended_at'))->not->toBeNull();
});

it('gives the overview outside an administration only (DATA-1)', function (): void {
    expect(fn () => $this->in($this->a, fn (): array => app(Access::class)->overview([$this->a->id])))->toThrow(LogicException::class, 'outside an administration');
});

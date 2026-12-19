<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Members\ChangeRole;
use Openbalans\Platform\Actions\Members\ListMembers;
use Openbalans\Platform\Actions\Members\MemberList;
use Openbalans\Platform\Actions\Members\MemberOutput;
use Openbalans\Platform\Actions\Members\MemberRefusal;
use Openbalans\Platform\Actions\Members\Purpose;
use Openbalans\Platform\Actions\Members\RemoveMember;
use Openbalans\Platform\Actions\Members\ResumeMember;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Models\User;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Members\HasMembers;

pest()->use(HasMembers::class);

beforeEach(fn () => $this->setUpMembers());

it('behaves the same through every entry point (ARC-2)', function (): void {
    app(CurrentAdministration::class)->set($this->a->id);
    $output = fn (string $name, Role $role): MemberOutput => new MemberOutput($this->{strtolower($name)}->id, $name, $role, Purpose::Member, null, false);

    SameEverywhere::prove(ListMembers::class, [], new MemberList([
        $output('Anna', Role::Owner), $output('Bram', Role::Bookkeeper), $output('Cas', Role::Preparer), $output('Dina', Role::Viewer),
    ]));
    SameEverywhere::prove(ChangeRole::class, ['user' => $this->bram->id, 'role' => 'viewer'], $output('Bram', Role::Viewer));
    SameEverywhere::prove(RemoveMember::class, ['user' => $this->bram->id], $output('Bram', Role::Bookkeeper));
    SameEverywhere::prove(ResumeMember::class, ['user' => $this->bram->id], $output('Bram', Role::Bookkeeper));
    SameEverywhere::prove(ChangeRole::class, ['user' => $this->anna->id, 'role' => 'viewer'], new Refused(MemberRefusal::LAST_OWNER));
});

it('lists the end date, the purpose and whether a member is suspended', function (): void {
    $this->enroll($this->a, $this->person('Eva'), Role::Viewer, ['purpose' => Purpose::Support, 'expires_at' => '2026-12-24 12:00:00', 'suspended_at' => '2026-12-19 12:00:00']);

    $members = $this->ask($this->dina, ListMembers::class)->members;
    $row = $this->logged()->sole();

    expect($members)->toHaveCount(5)
        ->and([$members[4]->name, $members[4]->purpose, $members[4]->expiresAt, $members[4]->isSuspended])->toBe(['Eva', Purpose::Support, '2026-12-24T12:00:00Z', true])
        ->and([$row->action, $row->subject_type, $row->subject_id, $row->changes])->toBe(['members.list', 'administration', (string) $this->a->id, null]);
});

it('changes a role and logs the old and the new one (AUD-1)', function (): void {
    $this->signInFreshly();

    $output = $this->ask($this->anna, ChangeRole::class, ['user' => $this->cas->id, 'role' => 'bookkeeper']);
    $row = $this->logged()->sole();

    expect($output->role)->toBe(Role::Bookkeeper)
        ->and($this->storedRole($this->cas))->toBe('bookkeeper')
        ->and([$row->action, $row->subject_type, $row->subject_id])->toBe(['members.change_role', 'user', (string) $this->cas->id])
        ->and(json_decode((string) $row->changes, true))->toBe(['role' => ['old' => 'preparer', 'new' => 'bookkeeper']]);
});

it('removes a member and keeps the history in the log (AUD-1)', function (): void {
    $this->signInFreshly();
    $this->ask($this->anna, RemoveMember::class, ['user' => $this->cas->id]);
    $row = $this->logged()->sole();

    expect($this->storedRole($this->cas))->toBeNull()
        ->and(DB::table('users')->where('id', $this->cas->id)->exists())->toBeTrue()
        ->and([$row->action, $row->subject_id])->toBe(['members.remove', (string) $this->cas->id])
        ->and(json_decode((string) $row->changes, true))->toBe(['role' => ['old' => 'preparer', 'new' => null]]);
});

it('resumes a suspended member, with the role it had', function (): void {
    $this->signInFreshly();
    DB::table('memberships')->where('user_id', $this->cas->id)->update(['suspended_at' => '2026-12-19 12:00:00']);

    $output = $this->ask($this->anna, ResumeMember::class, ['user' => $this->cas->id]);
    $row = $this->logged()->sole();

    expect([$output->role, $output->isSuspended])->toBe([Role::Preparer, false])
        ->and(json_decode((string) $row->changes, true))->toBe(['suspended' => ['old' => true, 'new' => false]])
        ->and($this->ask($this->cas, ListMembers::class)->members)->toHaveCount(4);
});

it('keeps the last active owner', function (string $action, array $input): void {
    $this->signInFreshly();
    // Neither of these counts: an owner of another administration and a suspended owner.
    $this->enroll($this->b, $this->bram, Role::Owner);
    $this->enroll($this->a, $eva = $this->person('Eva'), Role::Owner, ['suspended_at' => '2026-12-19 12:00:00']);
    $leave = fn () => $this->ask($this->anna, $action, ['user' => $this->anna->id, ...$input]);

    expect($this->refusal($leave)->refusal)->toBe(MemberRefusal::LAST_OWNER)
        ->and($this->storedRole($this->anna))->toBe('owner');

    $this->ask($this->anna, ResumeMember::class, ['user' => $eva->id]);
    $leave();

    expect($this->storedRole($this->anna))->not->toBe('owner')->and($this->storedRole($eva))->toBe('owner');
})->with([
    'demoted' => [ChangeRole::class, ['role' => 'bookkeeper']],
    'removed' => [RemoveMember::class, []],
]);

it('lets the last owner stay owner, and removes a suspended owner', function (): void {
    $this->signInFreshly();
    $this->enroll($this->a, $eva = $this->person('Eva'), Role::Owner, ['suspended_at' => '2026-12-19 12:00:00']);

    $this->ask($this->anna, RemoveMember::class, ['user' => $eva->id]);

    expect($this->ask($this->anna, ChangeRole::class, ['user' => $this->anna->id, 'role' => 'owner'])->role)->toBe(Role::Owner)
        ->and($this->storedRole($eva))->toBeNull();
});

it('makes nobody with an end date an owner, and lets support only view (SEC-11)', function (Purpose $purpose, string $role, string $refusal): void {
    $this->signInFreshly();
    $this->enroll($this->a, $eva = $this->person('Eva'), Role::Viewer, ['purpose' => $purpose, 'expires_at' => '2099-01-01 00:00:00']);

    expect($this->refusal(fn () => $this->ask($this->anna, ChangeRole::class, ['user' => $eva->id, 'role' => $role]))->refusal)->toBe($refusal)
        ->and($this->storedRole($eva))->toBe('viewer');
})->with([
    'owner with an end date' => [Purpose::Member, 'owner', MemberRefusal::OWNER_HAS_END_DATE],
    'support as owner' => [Purpose::Support, 'owner', MemberRefusal::SUPPORT_ONLY_VIEWS],
    'support as preparer' => [Purpose::Support, 'preparer', MemberRefusal::SUPPORT_ONLY_VIEWS],
]);

it('does not store a membership that breaks these rules (SEC-11)', function (Role $role, array $values): void {
    expect(fn () => $this->enroll($this->b, $this->cas, $role, $values))->toThrow(LogicException::class)
        ->and($this->storedRole($this->cas, $this->b->id))->toBeNull();
})->with([
    'owner with an end date' => [Role::Owner, ['expires_at' => '2099-01-01 00:00:00']],
    'support that writes' => [Role::Preparer, ['purpose' => Purpose::Support, 'expires_at' => '2099-01-01 00:00:00']],
    'support without an end date' => [Role::Viewer, ['purpose' => Purpose::Support]],
]);

it('changes members on the screen only (MCP-3)', function (string $action, array $input, EntryPoint $entryPoint): void {
    $this->signInFreshly();

    expect($this->refusal(fn () => $this->ask($this->anna, $action, ['user' => $this->cas->id, ...$input], $entryPoint))->refusal)->toBe(Refused::NEEDS_CONFIRMATION);
})->with([
    'role' => [ChangeRole::class, ['role' => 'viewer']],
    'remove' => [RemoveMember::class, []],
    'resume' => [ResumeMember::class, []],
])->with([EntryPoint::Api, EntryPoint::Command, EntryPoint::Job]);

it('asks for a fresh sign-in, which nobody has until signing in exists (SEC-3)', function (string $action, array $input): void {
    expect($this->refusal(fn () => $this->ask($this->anna, $action, ['user' => $this->cas->id, ...$input]))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN)
        ->and($this->logged()->sole()->refusal)->toBe('needs_fresh_sign_in')
        ->and($this->storedRole($this->cas))->toBe('preparer');
})->with([
    'role' => [ChangeRole::class, ['role' => 'viewer']],
    'remove' => [RemoveMember::class, []],
    'resume' => [ResumeMember::class, []],
]);

it('refuses AI that changes a role for the owner, until it has limits of its own (MCP-2, AI-1)', function (): void {
    $this->signInFreshly();
    $ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, (string) $this->anna->id));

    expect($this->refusal(fn () => $this->ask($ai, ChangeRole::class, ['user' => $this->cas->id, 'role' => 'viewer'], EntryPoint::Mcp))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->storedRole($this->cas))->toBe('preparer');
});

it('locks the administration before anything else, but only for somebody with access', function (): void {
    $this->signInFreshly();
    $queries = function (User $who): Collection {
        DB::flushQueryLog();
        DB::enableQueryLog();
        rescue(fn () => $this->ask($who, ChangeRole::class, ['user' => $this->cas->id, 'role' => 'viewer']), report: false);
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => preg_match('/administrations|^(insert|update|delete)|for (no key )?update|updlock/', $query) === 1)->values();
    };
    // PostgreSQL has a lock that lets others add log entries. SQLite has one writer at a time, so it needs none.
    $lock = ['pgsql' => 'for no key update', 'mysql' => 'for update', 'mariadb' => 'for update', 'sqlsrv' => 'updlock', 'sqlite' => 'select'][DB::getDriverName()];

    expect($queries($this->anna)->first())->toContain('administrations')->toContain($lock)
        ->and($queries($this->bram)->filter(fn (string $query): bool => ! str_starts_with($query, 'insert'))->all())->toBe([]);
});

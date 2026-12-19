<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Administrations\CreateForOwner;
use Openbalans\Platform\Actions\Administrations\InviteOwner;
use Openbalans\Platform\Actions\Administrations\WithdrawOwnerInvitation;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Installation\InstallationRefusal;
use Openbalans\Platform\Actions\Installation\StartInstallation;
use Openbalans\Platform\Actions\Invitations\InvitationOutput;
use Openbalans\Platform\Actions\Invitations\WithdrawnInvitation;
use Openbalans\Platform\Actions\Members\InviteMember;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Members\WithdrawInvitation;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\Users\InviteUser;
use Openbalans\Platform\Actions\Users\WithdrawUserInvitation;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\GrantedRight;
use Openbalans\Platform\Models\User;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Installation\HasInstallation;

pest()->use(HasInstallation::class);

beforeEach(function (): void {
    $this->travelTo('2026-12-19 12:00:00 UTC');
    $this->setUpInstallation();
    $this->stored = fn (int $id): array => (array) DB::table('invitations')->where('id', $id)->sole();
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $anna = new Requester(RequesterKind::User, (string) $this->anna->id);
    $generated = ['invitation', 'token'];
    $invitation = $this->ask($this->anna, InviteMember::class, ['email' => 'frits@example.org', 'role' => 'viewer'])->invitation;
    $account = $this->askOutside($this->eva, InviteUser::class, ['email' => 'frits@example.org'])->invitation;
    $cafe = $this->askOutside($this->eva, CreateForOwner::class, ['name' => 'Cafe C', 'ownerEmail' => 'frits@example.org']);
    SameEverywhere::prove(InviteUser::class, ['email' => 'frits@example.org'], new InvitationOutput(0, '', '2026-12-26T12:00:00Z'), generated: $generated, requester: new Requester(RequesterKind::User, (string) $this->eva->id));

    $eva = new Requester(RequesterKind::User, (string) $this->eva->id);
    SameEverywhere::prove(WithdrawUserInvitation::class, ['invitation' => $account], new WithdrawnInvitation($account), requester: $eva);
    SameEverywhere::prove(WithdrawOwnerInvitation::class, ['invitation' => $cafe->invitation], new WithdrawnInvitation($cafe->invitation), requester: $eva);
    SameEverywhere::prove(InviteOwner::class, ['administration' => $cafe->administration, 'email' => 'greet@example.org'], new InvitationOutput(0, '', '2026-12-20T12:00:00Z'), generated: $generated, requester: $eva);

    app(CurrentAdministration::class)->set($this->a->id);
    SameEverywhere::prove(InviteMember::class, ['email' => 'frits@example.org', 'role' => 'viewer'], new InvitationOutput(0, '', '2026-12-26T12:00:00Z'), generated: $generated, requester: $anna);
    SameEverywhere::prove(WithdrawInvitation::class, ['invitation' => $invitation], new WithdrawnInvitation($invitation), requester: $anna);

    GrantedRight::query()->delete();
    SameEverywhere::prove(StartInstallation::class, [], new InvitationOutput(0, '', '2026-12-19T13:00:00Z'), generated: $generated, requester: $this->command());
});

it('invites a member, and stores only the hash of the link (SEC-12)', function (): void {
    $output = $this->ask($this->anna, InviteMember::class, ['email' => ' Frits@Example.org ', 'role' => 'preparer']);
    $stored = ($this->stored)($output->invitation);
    $row = $this->logged()->sole();

    expect($output->token)->toMatch('/^[0-9a-f]{64}$/')
        ->and($stored['token_hash'])->toBe(hash('sha256', $output->token))
        ->and(json_encode([$stored, $row, $this->securityLog()]))->not->toContain($output->token)
        ->and([$stored['purpose'], (int) $stored['administration_id'], $stored['role'], $stored['email'], (int) $stored['invited_by']])
        ->toBe(['member', $this->a->id, 'preparer', 'frits@example.org', $this->anna->id])
        ->and([$row->subject_type, $row->subject_id])->toBe(['invitation', (string) $output->invitation])
        ->and(json_decode((string) $row->changes, true))->toBe(['role' => ['old' => null, 'new' => 'preparer'], 'expires_at' => ['old' => null, 'new' => '2026-12-26T12:00:00Z']])
        ->and(json_encode($row))->not->toContain('rits@');
});

it('gives every invitation another link', function (): void {
    $invite = fn (): string => $this->ask($this->anna, InviteMember::class, ['email' => 'frits@example.org', 'role' => 'viewer'])->token;

    expect($invite())->not->toBe($invite());
});

it('keeps a link shorter when it gives more', function (string $action, array $input, string $expiresAt): void {
    $output = $action === InviteMember::class
        ? $this->ask($this->anna, $action, ['email' => 'frits@example.org', ...$input])
        : $this->askOutside($this->eva, $action, ['email' => 'frits@example.org', ...$input]);

    expect($output->expiresAt)->toBe($expiresAt)->and(substr((string) ($this->stored)($output->invitation)['expires_at'], 0, 19))->toBe(strtr($expiresAt, ['T' => ' ', 'Z' => '']));
})->with([
    'bookkeeper' => [InviteMember::class, ['role' => 'bookkeeper'], '2026-12-26T12:00:00Z'],
    'owner' => [InviteMember::class, ['role' => 'owner'], '2026-12-20T12:00:00Z'],
    'account' => [InviteUser::class, [], '2026-12-26T12:00:00Z'],
    'account with a right' => [InviteUser::class, ['createAdministrations' => true], '2026-12-20T12:00:00Z'],
]);

it('invites an account with rights, and logs which ones', function (): void {
    $output = $this->askOutside($this->eva, InviteUser::class, ['email' => 'frits@example.org', 'manageInstallation' => true]);
    $row = $this->securityLog()->sole();

    expect(json_decode((string) ($this->stored)($output->invitation)['installation_rights'], true))->toBe(['manage_installation'])
        ->and(($this->stored)($output->invitation)['purpose'])->toBe('user')
        ->and(json_decode((string) $row->changes, true))->toBe([
            'create_administrations' => ['old' => null, 'new' => false], 'manage_installation' => ['old' => null, 'new' => true], 'expires_at' => ['old' => null, 'new' => '2026-12-20T12:00:00Z'],
        ])
        ->and(json_encode($row))->not->toContain('frits');
});

it('gives the same answer for an address with and without an account', function (string $action, array $input): void {
    $answer = function (string $email) use ($action, $input): array {
        $output = $action === InviteMember::class
            ? $this->ask($this->anna, $action, ['email' => $email, ...$input])
            : $this->askOutside($this->eva, $action, ['email' => $email, ...$input]);

        return [strlen($output->token), $output->expiresAt];
    };

    // Eva has an account, Bram is a member already, and nobody knows Frits.
    expect($answer('eva@example.org'))->toBe($answer('frits@example.org'))->toBe($answer('bram@example.org'));
})->with(['member' => [InviteMember::class, ['role' => 'viewer']], 'account' => [InviteUser::class, []]]);

it('refuses an address that is none, without repeating it (SEC-12)', function (): void {
    $refused = $this->refusal(fn () => $this->ask($this->anna, InviteMember::class, ['email' => 'nobody', 'role' => 'viewer']));

    expect([$refused->refusal, $refused->fields, $refused->getPrevious()])->toBe([Refused::INVALID_INPUT, ['email' => 'invalid'], null]);
});

it('lets only an owner invite and withdraw', function (): void {
    foreach ([$this->bram, $this->eva] as $who) {
        expect($this->refusal(fn () => $this->ask($who, InviteMember::class, ['email' => 'frits@example.org', 'role' => 'viewer']))->refusal)->toBe(Refused::FORBIDDEN)
            ->and($this->refusal(fn () => $this->ask($who, WithdrawInvitation::class, ['invitation' => 1]))->refusal)->toBe(Refused::FORBIDDEN);
    }
});

it('withdraws an invitation once', function (): void {
    $id = $this->ask($this->anna, InviteMember::class, ['email' => 'frits@example.org', 'role' => 'viewer'])->invitation;
    $withdraw = fn () => $this->ask($this->anna, WithdrawInvitation::class, ['invitation' => $id]);
    $withdraw();

    expect(($this->stored)($id)['revoked_at'])->not->toBeNull()
        ->and(json_decode((string) $this->logged()->last()->changes, true))->toBe(['role' => ['old' => 'viewer', 'new' => null]])
        ->and($this->refusal($withdraw)->refusal)->toBe(Refused::NOT_FOUND);
});

it('cannot see or withdraw an invitation of another administration (DATA-1)', function (): void {
    $this->enroll($this->b, $this->bram, Role::Owner);
    $id = $this->ask($this->anna, InviteMember::class, ['email' => 'frits@example.org', 'role' => 'viewer'])->invitation;
    $account = $this->askOutside($this->eva, InviteUser::class, ['email' => 'frits@example.org'])->invitation;
    $answer = function (int $invitation): array {
        $refused = $this->refusal(fn () => $this->ask($this->bram, WithdrawInvitation::class, ['invitation' => $invitation], administration: $this->b->id));

        return [$refused->refusal, $refused->fields, $refused->getMessage()];
    };

    expect($answer($id))->toBe($answer(999_999))->and($answer($account))->toBe($answer(999_999))
        ->and($answer($id)[0])->toBe(Refused::NOT_FOUND)
        ->and(($this->stored)($id)['revoked_at'])->toBeNull();
});

it('withdraws an invitation for an account, and nothing else', function (): void {
    $id = $this->askOutside($this->eva, InviteUser::class, ['email' => 'frits@example.org'])->invitation;
    $withdraw = fn (int $invitation) => $this->askOutside($this->eva, WithdrawUserInvitation::class, ['invitation' => $invitation]);
    $member = $this->ask($this->anna, InviteMember::class, ['email' => 'frits@example.org', 'role' => 'viewer'])->invitation;
    $owner = $this->askOutside($this->eva, CreateForOwner::class, ['name' => 'Cafe C', 'ownerEmail' => 'frits@example.org'])->invitation;
    $withdraw($id);

    expect(($this->stored)($id)['revoked_at'])->not->toBeNull();

    foreach ([$id, $member, $owner, 999_999] as $invitation) {
        expect($this->refusal(fn () => $withdraw($invitation))->refusal)->toBe(Refused::NOT_FOUND);
    }

    expect(($this->stored)($member)['revoked_at'])->toBeNull()->and(($this->stored)($owner)['revoked_at'])->toBeNull()
        ->and($this->refusal(fn () => $this->askOutside($this->anna, WithdrawUserInvitation::class, ['invitation' => $id]))->refusal)->toBe(Refused::FORBIDDEN);
});

it('lets only the maker withdraw the invitation of the first owner, and make a new one', function (): void {
    $this->give($this->bram, InstallationRight::CreateAdministrations);
    $cafe = $this->askOutside($this->eva, CreateForOwner::class, ['name' => 'Cafe C', 'ownerEmail' => 'frits@example.org']);
    $withdraw = fn (User $who) => $this->askOutside($who, WithdrawOwnerInvitation::class, ['invitation' => $cafe->invitation]);
    $invite = fn (User $who, int $administration) => $this->askOutside($who, InviteOwner::class, ['administration' => $administration, 'email' => 'greet@example.org']);

    expect($this->refusal(fn () => $withdraw($this->bram))->refusal)->toBe(Refused::NOT_FOUND)
        ->and($this->refusal(fn () => $invite($this->bram, $cafe->administration))->refusal)->toBe(Refused::NOT_FOUND)
        ->and($this->refusal(fn () => $invite($this->eva, $this->a->id))->refusal)->toBe(Refused::NOT_FOUND)
        ->and($this->refusal(fn () => $invite($this->eva, 999_999))->refusal)->toBe(Refused::NOT_FOUND);

    $withdraw($this->eva);
    $second = $invite($this->eva, $cafe->administration);
    $third = $invite($this->eva, $cafe->administration);

    expect(array_map(fn (int $id): bool => ($this->stored)($id)['revoked_at'] === null, [$cafe->invitation, $second->invitation, $third->invitation]))->toBe([false, false, true])
        ->and(json_encode($this->securityLog()))->not->toContain('greet');

    $this->enroll(Administration::query()->findOrFail($cafe->administration), $this->cas, Role::Viewer);
    expect($this->refusal(fn () => $invite($this->eva, $cafe->administration))->refusal)->toBe(Refused::NOT_FOUND);
});

it('finds the open invitations of somebody by an index', function (): void {
    expect(array_column(Schema::getIndexes('invitations'), 'columns'))->toContain(['invited_by', 'purpose']);
});

it('starts the installation with a command, until there is an administrator', function (): void {
    $start = fn () => $this->askOutside($this->command(), StartInstallation::class, [], EntryPoint::Command);
    expect($this->refusal($start)->refusal)->toBe(InstallationRefusal::HAS_ADMINISTRATOR);

    GrantedRight::query()->where('right', InstallationRight::ManageInstallation)->delete();
    $output = $start();
    $stored = ($this->stored)($output->invitation);

    expect($output->expiresAt)->toBe('2026-12-19T13:00:00Z')
        ->and([$stored['purpose'], $stored['email'], $stored['invited_by'], json_decode((string) $stored['installation_rights'], true)])
        ->toBe(['install', null, null, ['create_administrations', 'manage_installation']])
        ->and(json_decode((string) $this->securityLog()->last()->changes, true))->toBe(['expires_at' => ['old' => null, 'new' => '2026-12-19T13:00:00Z']])
        ->and($this->refusal(fn () => $this->askOutside($this->anna, StartInstallation::class))->refusal)->toBe(Refused::FORBIDDEN);
});

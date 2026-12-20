<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Administrations\AssignOwner;
use Openbalans\Platform\Actions\Administrations\CreateForOwner;
use Openbalans\Platform\Actions\Administrations\InviteOwner;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Installation\StartInstallation;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Members\ChangeRole;
use Openbalans\Platform\Actions\Members\InviteMember;
use Openbalans\Platform\Actions\Members\LeaveAdministration;
use Openbalans\Platform\Actions\Members\MemberRefusal;
use Openbalans\Platform\Actions\Members\RemoveMember;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Members\WithdrawInvitation;
use Openbalans\Platform\Actions\Probes\GuestProbe;
use Openbalans\Platform\Actions\Probes\UseLink;
use Openbalans\Platform\Actions\Users\GrantRight;
use Openbalans\Platform\Actions\Users\InviteUser;
use Openbalans\Platform\Actions\Users\RevokeRight;
use Openbalans\Platform\Invitations\InvitationLinks;
use Openbalans\Platform\Invitations\Invitations;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\GrantedRight;
use Openbalans\Platform\Models\Invitation;
use Openbalans\Platform\Models\User;
use Tests\Support\Installation\HasInstallation;

pest()->use(HasInstallation::class);

// Accepting an invitation is more than using the link; a probe of a guest stands in for it here.
beforeEach(function (): void {
    $this->travelTo('2026-12-19 12:00:00 UTC');
    $this->setUpInstallation();
    $this->allowGuests();
    $this->consume = function (string $token, string $email = 'frits@example.org'): Invitation {
        $this->askOutside($this->guest(), UseLink::class, ['token' => $token, 'email' => $email]);

        return Invitation::query()->where('token_hash', hash('sha256', $token))->sole();
    };
    $this->isRefused = fn (string $token): bool => $this->refusal(fn () => ($this->consume)($token))->refusal === LinkFailure::INVALID_LINK
        && $this->refusal(fn () => app(InvitationLinks::class)->open($token))->refusal === LinkFailure::INVALID_LINK;
    $this->invite = fn (string $role = 'viewer', ?User $by = null) => $this->ask($by ?? $this->anna, InviteMember::class, ['email' => 'frits@example.org', 'role' => $role]);
});

it('works once, and opening does not use it up', function (): void {
    $token = ($this->invite)()->token;
    app(InvitationLinks::class)->open($token);
    $invitation = ($this->consume)($token);

    expect([$invitation->role, $invitation->administration_id, $invitation->email])->toBe([Role::Viewer, $this->a->id, 'frits@example.org'])
        ->and($invitation->used_at)->not->toBeNull()
        ->and(($this->isRefused)($token))->toBeTrue();
});

it('works only for the address that was invited', function (): void {
    $token = ($this->invite)()->token;

    expect($this->refusal(fn () => ($this->consume)($token, 'bram@example.org'))->refusal)->toBe(LinkFailure::INVALID_LINK)
        ->and($this->refusal(fn () => ($this->consume)($token, 'nobody'))->fields)->toBe(['email' => 'invalid'])
        ->and(($this->consume)($token, ' Frits@Example.org ')->used_at)->not->toBeNull();
});

it('stays usable when the action that used it fails', function (): void {
    $token = ($this->invite)()->token;
    $this->probe(function () use ($token): never {
        app(InvitationLinks::class)->consume($token, 'frits@example.org');

        throw new Refused('too_weak');
    });
    $this->refusal(fn () => $this->askOutside($this->guest(), GuestProbe::class, ['id' => 1]));

    expect(($this->consume)($token)->role)->toBe(Role::Viewer);
});

it('refuses an empty link', function (): void {
    expect($this->refusal(fn () => app(InvitationLinks::class)->open(''))->refusal)->toBe(LinkFailure::INVALID_LINK);
});

it('looks without locks, and locks nothing for a link that does not exist', function (): void {
    $locks = function (Closure $work): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        rescue($work, report: false);
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => preg_match('/for (no key )?update|updlock|administrations["`\\]]/', $query) === 1)->count();
    };
    $member = ($this->invite)()->token;
    $account = $this->askOutside($this->eva, InviteUser::class, ['email' => 'frits@example.org'])->token;

    expect($locks(fn () => app(InvitationLinks::class)->open($member)))->toBe(0)
        ->and($locks(fn () => app(InvitationLinks::class)->open($account)))->toBe(0)
        ->and($locks(fn () => ($this->consume)(str_repeat('a', 64))))->toBe(0)
        ->and($locks(fn () => ($this->consume)($member)))->toBeGreaterThan(0);
});

it('uses a link in an action only (ARC-2)', function (): void {
    $token = ($this->invite)()->token;

    expect(fn () => app(InvitationLinks::class)->consume($token, 'frits@example.org'))->toThrow(LogicException::class, 'outside an action')
        ->and(fn () => app(Invitations::class)->forFirstAdministrator())->toThrow(LogicException::class, 'outside an action');
});

it('refuses every link that was not given out, with one code and no account (SEC-5)', function (Closure $token): void {
    $users = DB::table('users')->count();

    expect(($this->isRefused)($token->call($this)))->toBeTrue()->and(DB::table('users')->count())->toBe($users)
        ->and($this->securityLog()->last()->refusal)->toBe(LinkFailure::INVALID_LINK);
})->with([
    'unknown' => [fn (): string => str_repeat('a', 64)],
    'the hash from a stolen database' => [fn (): string => Invitation::query()->findOrFail(($this->invite)()->invitation)->token_hash],
    'in capitals' => [fn (): string => strtoupper((string) ($this->invite)()->token)],
    'withdrawn' => [function (): string {
        $output = ($this->invite)();
        $this->ask($this->anna, WithdrawInvitation::class, ['invitation' => $output->invitation]);

        return $output->token;
    }],
]);

it('ends at its end date, to the second', function (): void {
    $token = ($this->invite)()->token;

    $this->travelTo('2026-12-26 11:59:59 UTC');
    expect(app(InvitationLinks::class)->open($token)->role)->toBe(Role::Viewer);

    $this->travelTo('2026-12-26 12:00:00 UTC');
    expect(($this->isRefused)($token))->toBeTrue();
});

it('withdraws for good what somebody invited as an owner, when that ends', function (Closure $end): void {
    $this->enroll($this->a, $this->eva, Role::Owner);
    $token = ($this->invite)()->token;
    $other = ($this->invite)(by: $this->eva)->token;
    $end->call($this);
    expect(($this->isRefused)($token))->toBeTrue()
        ->and(json_decode((string) $this->logged()->concat($this->securityLog())->firstWhere('subject_type', 'user')->changes, true)['open_invitations'])->toBe(['old' => 1, 'new' => 0]);

    DB::table('memberships')->where('user_id', $this->anna->id)->delete();
    $this->enroll($this->a, $this->anna, Role::Owner);

    expect(($this->isRefused)($token))->toBeTrue()->and(($this->consume)($other)->role)->toBe(Role::Viewer);
})->with([
    'demoted' => [fn () => $this->ask($this->eva, ChangeRole::class, ['user' => $this->anna->id, 'role' => 'bookkeeper'])],
    'removed' => [fn () => $this->ask($this->eva, RemoveMember::class, ['user' => $this->anna->id])],
    'left' => [fn () => $this->askOutside($this->anna, LeaveAdministration::class, ['administration' => $this->a->id])],
]);

it('refuses as long as the inviter is suspended', function (): void {
    $token = ($this->invite)()->token;
    DB::table('memberships')->where('user_id', $this->anna->id)->update(['suspended_at' => '2026-12-19 12:00:00']);

    expect(($this->isRefused)($token))->toBeTrue();
});

it('withdraws for good what somebody invited with a right, when that is revoked', function (string $right): void {
    $this->give($this->bram, InstallationRight::ManageInstallation);
    $account = $this->askOutside($this->eva, InviteUser::class, ['email' => 'frits@example.org'])->token;
    $owner = $this->askOutside($this->eva, CreateForOwner::class, ['name' => 'Cafe C', 'ownerEmail' => 'frits@example.org'])->token;
    [$lost, $kept] = $right === 'manage_installation' ? [$account, $owner] : [$owner, $account];

    $this->askOutside($this->bram, RevokeRight::class, ['user' => $this->eva->id, 'right' => $right]);
    $this->askOutside($this->bram, GrantRight::class, ['user' => $this->eva->id, 'right' => $right]);

    expect(($this->isRefused)($lost))->toBeTrue()->and(($this->consume)($kept)->used_at)->not->toBeNull();
})->with(['manage_installation', 'create_administrations']);

it('refuses as soon as the inviter has no right, withdrawn or not (SEC-5)', function (string $right, string $action, array $input): void {
    $token = $this->askOutside($this->eva, $action, $input)->token;
    // Around the action, so the invitation itself stays open.
    DB::table('installation_rights')->where('user_id', $this->eva->id)->where('right', $right)->delete();

    expect(($this->isRefused)($token))->toBeTrue()->and(DB::table('invitations')->value('revoked_at'))->toBeNull();
})->with([
    'account' => ['manage_installation', InviteUser::class, ['email' => 'frits@example.org']],
    'first owner' => ['create_administrations', CreateForOwner::class, ['name' => 'Cafe C', 'ownerEmail' => 'frits@example.org']],
]);

it('lets the maker of a new administration invite its first owner, until there ever was a member', function (): void {
    $output = $this->askOutside($this->eva, CreateForOwner::class, ['name' => 'Cafe C', 'ownerEmail' => 'frits@example.org']);
    expect(app(InvitationLinks::class)->open($output->token)->role)->toBe(Role::Owner);

    // Without an action that withdraws the link, and gone again at once.
    $membership = $this->enroll(Administration::query()->findOrFail($output->administration), $this->bram, Role::Viewer);
    DB::table('memberships')->where('id', $membership->id)->delete();

    expect(($this->isRefused)($output->token))->toBeTrue();
});

it('gives an administration with a suspended owner to nobody else', function (): void {
    $frits = $this->person('Frits');
    $output = $this->askOutside($this->eva, CreateForOwner::class, ['name' => 'Cafe C', 'ownerEmail' => 'greet@example.org']);
    $this->askOutside($this->command(), AssignOwner::class, ['administration' => $output->administration, 'email' => 'frits@example.org', 'user' => $frits->id], EntryPoint::Command, 'Invented');
    DB::table('memberships')->where('user_id', $frits->id)->update(['suspended_at' => '2026-12-19 12:00:00']);

    expect($this->refusal(fn () => $this->askOutside($frits, LeaveAdministration::class, ['administration' => $output->administration]))->refusal)->toBe(MemberRefusal::LAST_OWNER)
        ->and(($this->isRefused)($output->token))->toBeTrue()
        ->and(DB::table('invitations')->where('id', $output->invitation)->value('revoked_at'))->not->toBeNull()
        ->and($this->refusal(fn () => $this->askOutside($this->eva, InviteOwner::class, ['administration' => $output->administration, 'email' => 'greet@example.org']))->refusal)->toBe(Refused::NOT_FOUND);
});

it('withdraws every open invitation of an administration that gets another owner', function (): void {
    $token = ($this->invite)()->token;
    $this->askOutside($this->command(), AssignOwner::class, ['administration' => $this->a->id, 'email' => 'bram@example.org', 'user' => $this->bram->id], EntryPoint::Command, 'Invented');

    expect(($this->isRefused)($token))->toBeTrue()
        ->and(json_decode((string) $this->securityLog()->firstWhere('action', 'administrations.assign_owner')->changes, true)['open_invitations'])->toBe(['old' => 1, 'new' => 0]);
});

it('only accepts the last link of the installation, for an hour, until there is an administrator', function (): void {
    GrantedRight::query()->delete();
    $start = fn (): string => $this->askOutside($this->command(), StartInstallation::class, [], EntryPoint::Command)->token;
    $first = $start();
    $second = $start();

    expect(($this->isRefused)($first))->toBeTrue()
        ->and(app(InvitationLinks::class)->open($second)->installation_rights)->toBe(['create_administrations', 'manage_installation']);

    $this->travelTo('2026-12-19 13:00:00 UTC');
    expect(($this->isRefused)($second))->toBeTrue();

    $third = $start();
    $this->give($this->eva, InstallationRight::ManageInstallation);
    expect(($this->isRefused)($third))->toBeTrue();
});

it('does not show the hash or the address of an invitation by accident (SEC-12)', function (): void {
    $invitation = Invitation::query()->findOrFail(($this->invite)()->invitation);

    expect($invitation->toJson())->not->toContain($invitation->token_hash)->not->toContain('frits');
});

<?php

declare(strict_types=1);

use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Administrations\Person;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Installation\InstallationRefusal;
use Openbalans\Platform\Actions\Invitations\AcceptAsNew;
use Openbalans\Platform\Actions\Invitations\AcceptInvitation;
use Openbalans\Platform\Actions\Invitations\InvitationOutput;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Invitations\OpenInvitation;
use Openbalans\Platform\Actions\Invitations\StartAppOutcome;
use Openbalans\Platform\Actions\Invitations\StartPasskeyOutcome;
use Openbalans\Platform\Actions\Members\ResumeMember;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\SignIns\AppQuestion;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\SignIns\StartPasskey;
use Openbalans\Platform\Actions\Users\CreateRecoveryLink;
use Openbalans\Platform\Actions\Users\OpenedRecovery;
use Openbalans\Platform\Actions\Users\OpenRecovery;
use Openbalans\Platform\Actions\Users\PreviewRecovery;
use Openbalans\Platform\Actions\Users\ProofKind;
use Openbalans\Platform\Actions\Users\Recover;
use Openbalans\Platform\Actions\Users\Recovered;
use Openbalans\Platform\Actions\Users\RecoveryDetails;
use Openbalans\Platform\Actions\Users\RecoveryPreview;
use Openbalans\Platform\Actions\Users\RevokeRight;
use Openbalans\Platform\Actions\Users\StartRecovery;
use Openbalans\Platform\Actions\Users\StartRecoveryApp;
use Openbalans\Platform\Actions\Users\StartRecoveryPasskey;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\RecoveryCodes;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\SignIns\FakePasskey;
use Tests\Support\SignIns\RecoversAccounts;

pest()->use(RecoversAccounts::class);

beforeEach(function (): void {
    $this->setUpInvitations();
    $this->open = fn (string $token): OpenedRecovery => $this->askOutside($this->guest(), OpenRecovery::class, ['token' => $token]);
    $this->suspended = fn (User $user): array => DB::table('memberships')->where('user_id', $user->id)->whereNotNull('suspended_at')->orderBy('administration_id')->pluck('administration_id')->map(fn (mixed $number): int => (int) $number)->all();
    $this->expectNothingChanged = function (Closure $work): void {
        $read = fn (): array => array_map(fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(), ['users', 'memberships', 'passkeys', 'recovery_codes', 'sign_ins']);
        $before = $read();
        $work();
        // Only how often somebody guessed, see RecoveryAbuseTest.
        DB::table('users')->update(['proof_failures' => 0]);
        expect($read())->toEqual($before);
    };
});

$invalid = new LinkFailure(LinkFailure::INVALID_LINK, null, []);

it('behaves the same through every entry point (ARC-2)', function () use ($invalid): void {
    $eva = new Requester(RequesterKind::User, (string) $this->eva->id);
    $token = $this->recoveryLink($this->anna);
    $method = $this->newAppFor($token);
    $server = ['email' => 'anna@example.org', 'user' => $this->anna->id];
    Event::listen(JobProcessing::class, fn () => $this->visit());
    $link = new InvitationOutput(0, '', '2026-12-19T13:00:00Z');

    SameEverywhere::prove(CreateRecoveryLink::class, ['user' => $this->anna->id], $link, generated: ['invitation', 'token'], requester: $eva);
    SameEverywhere::prove(PreviewRecovery::class, ['email' => 'anna@example.org'], new RecoveryPreview(new Person($this->anna->id, 'Anna'), '2026-12-19', null), requester: $this->command());
    SameEverywhere::prove(StartRecovery::class, $server, $link, 'Invented reason', generated: ['invitation', 'token'], requester: $this->command());
    SameEverywhere::prove(OpenRecovery::class, ['token' => $token], new OpenedRecovery(new RecoveryDetails('anna@example.org', [ProofKind::Password]), null));
    SameEverywhere::prove(StartRecoveryApp::class, ['token' => $token, 'password' => self::NEW_PASSWORD], new StartAppOutcome(new AppQuestion('', '', ''), null), generated: ['app'], isLogged: false);
    SameEverywhere::prove(StartRecoveryPasskey::class, ['token' => $token], new StartPasskeyOutcome(new PasskeyQuestion(''), null), generated: ['passkey'], isLogged: false);
    SameEverywhere::prove(Recover::class, ['token' => $token, ...$method, 'withoutProof' => true], new Recovered(new SignInOutcome(null, null, null), [], 1, null), generated: ['signIn', 'recoveryCodes']);
    SameEverywhere::prove(Recover::class, ['token' => 'made up', ...$method, 'withoutProof' => true], new Recovered(null, [], 0, $invalid));
});

it('makes a link for an hour that ends the earlier one, and logs for whom', function () use ($invalid): void {
    $old = $this->recoveryLink($this->anna);
    $new = $this->recoveryLink($this->anna);
    $log = $this->securityLog()->last();
    $number = (int) DB::table('invitations')->max('id');

    expect(($this->open)($old)->failure)->toEqual($invalid)->and(($this->open)($new)->failure)->toBeNull()
        ->and([$log->action, $log->subject_type, $log->subject_id, $log->delete_after])->toBe(['users.create_recovery_link', 'user', (string) $this->anna->id, null])
        ->and(json_decode((string) $log->changes, true))->toBe(['recovery_link' => ['old' => null, 'new' => $number], 'expires_at' => ['old' => null, 'new' => '2026-12-19T13:00:00Z']]);
    $this->travel(1)->hours();
    expect(($this->open)($new)->failure)->toEqual($invalid);
});

it('makes no link for oneself, somebody who is blocked or nobody', function (): void {
    $this->bram->forceFill(['blocked_at' => now()])->save();
    $refusal = fn (int $user): string => $this->refusal(fn () => $this->askOutside($this->eva, CreateRecoveryLink::class, ['user' => $user]))->refusal;
    $onServer = fn (string $email): string => $this->refusal(fn () => $this->askOutside($this->command(), StartRecovery::class, ['email' => $email, 'user' => $this->bram->id], EntryPoint::Command, 'Invented'))->refusal;

    expect([$refusal($this->eva->id), $refusal($this->bram->id), $refusal(999_999)])->toBe([InstallationRefusal::OWN_ACCOUNT, InstallationRefusal::USER_BLOCKED, Refused::NOT_FOUND])
        ->and($this->refusal(fn () => $this->askOutside($this->anna, CreateRecoveryLink::class, ['user' => $this->bram->id]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and([$onServer('bram@example.org'), $onServer('cas@example.org')])->toBe([InstallationRefusal::USER_BLOCKED, InstallationRefusal::OTHER_USER])
        ->and(DB::table('invitations')->count())->toBe(0);
});

it('tells a guest only the address and which proof it can take', function (Closure $arrange, array $proofs): void {
    $arrange->call($this);
    $token = $this->recoveryLink($this->anna);
    $options = $this->askOutside($this->guest(), StartRecoveryPasskey::class, ['token' => $token])->passkey->options;

    expect(($this->open)($token))->toEqual(new OpenedRecovery(new RecoveryDetails('anna@example.org', $proofs), null))
        ->and(json_decode($options, true)['user'])->toMatchArray(['name' => 'anna@example.org', 'displayName' => 'anna@example.org'])
        ->and($options)->not->toContain($this->stored($this->anna)->webauthn_handle)->and(json_decode($options, true)['excludeCredentials'] ?? [])->toBe([]);
})->with([
    'password and app' => [fn (): null => null, [ProofKind::Password]],
    'codes too' => [fn (): array => app(RecoveryCodes::class)->renew($this->anna->id), [ProofKind::Password, ProofKind::RecoveryCode]],
    'app whose key is gone' => [fn (): int => DB::table('users')->where('id', $this->anna->id)->update(['totp_secret' => 'damaged']), [ProofKind::Password]],
    'only a passkey' => [function (): void {
        $this->giveMethod($this->anna, ['password' => null, 'totp_secret' => null, 'totp_confirmed_at' => null]);
        new FakePasskey()->belongsTo($this->anna);
    }, []],
]);

it('replaces every method with a right proof, and keeps the memberships (example 29)', function (string $kind, Closure $proof): void {
    $phone = new FakePasskey;
    $phone->belongsTo($this->anna);
    $codes = app(RecoveryCodes::class)->renew($this->anna->id);
    $this->anna->forceFill(['password_failures' => 7, 'code_failures' => 10, 'password_wait_until' => now()->addMinutes(15)])->save();
    $old = $this->signedIn($this->anna);
    $this->visit();
    $token = $this->recoveryLink($this->anna);
    $given = $proof->call($this, $codes);
    $outcome = $this->recover($token, [...$this->newAppFor($token), 'proofKind' => $kind, 'proof' => $given]);
    $row = $this->stored($this->anna);

    expect([$outcome->failure, $outcome->suspendedMemberships])->toBe([null, 0])->and((string) $row->password_set_at)->toStartWith('2026-12-19 12:00:00')->and($outcome->recoveryCodes)->toHaveCount(10)
        ->and(($this->suspended)($this->anna))->toBe([])
        ->and(DB::table('sign_ins')->whereNull('revoked_at')->pluck('token_hash')->all())->toBe([hash('sha256', (string) $outcome->signIn->token)])
        ->and(DB::table('sign_ins')->where('id', $old->id)->value('revoked_at'))->not->toBeNull()
        ->and(DB::table('passkeys')->where('user_id', $this->anna->id)->count())->toBe(0)
        ->and(DB::table('recovery_codes')->where('user_id', $this->anna->id)->count())->toBe(10)
        ->and([(int) $row->password_failures, (int) $row->code_failures, $row->password_wait_until])->toBe([0, 0, null])
        ->and(json_decode((string) $this->securityLog()->last()->changes, true))->toBe([
            'recovery_link' => ['old' => (int) DB::table('invitations')->value('id'), 'new' => null], 'proof' => ['old' => null, 'new' => $kind], 'method' => ['old' => null, 'new' => 'password'],
        ])
        ->and($this->securityLog()->last()->delete_after)->toBeNull()
        ->and($this->tryToSignIn(code: $codes[1])->token)->toBeNull()->and($this->signInWithPasskey($phone)->token)->toBeNull()
        ->and($this->tryToSignIn(self::NEW_PASSWORD, $outcome->recoveryCodes[0])->token)->not->toBeNull()
        ->and(($this->open)($token)->failure?->code)->toBe(LinkFailure::INVALID_LINK);
})->with([
    'password' => ['password', fn (): string => self::PASSWORD],
    'recovery code' => ['recovery_code', fn (array $codes): string => $codes[0]],
]);

it('gives an address back to its real owner without proof (ADR-0013)', function (): void {
    // Anna opens her own link for the address of Frits, and even gets a place in another administration with it.
    $phone = new FakePasskey;
    $taken = $this->accept($this->withPasskey($this->link(), passkey: $phone));
    $frits = User::query()->where('email', self::FRITS)->sole();
    $this->signedIn($frits);
    $this->askOutside($frits, AcceptInvitation::class, ['token' => $this->link('first_owner')]);
    $this->visit();
    $handle = $this->stored($frits)->webauthn_handle;
    expect($this->signInWithPasskey($phone, $handle)->token)->not->toBeNull();
    $this->give($frits, InstallationRight::CreateAdministrations);
    $administrations = DB::table('memberships')->where('user_id', $frits->id)->orderBy('administration_id')->pluck('administration_id')->map(fn (mixed $number): int => (int) $number)->all();

    $token = $this->recoveryLink($frits);
    $outcome = $this->recover($token, [...$this->newAppFor($token), 'withoutProof' => true]);
    $changes = json_decode((string) $this->securityLog()->last()->changes, true);

    expect([$outcome->failure, $outcome->suspendedMemberships])->toBe([null, 2])->and(($this->suspended)($frits))->toBe($administrations)->and($administrations)->toHaveCount(2)
        ->and([$changes['proof']['new'], $changes['suspended_in']['new']])->toBe(['none', implode(',', $administrations)])
        // Nothing of Anna works any more.
        ->and($this->signInWithPasskey($phone, $handle)->token)->toBeNull()
        ->and(DB::table('passkeys')->where('user_id', $frits->id)->count())->toBe(0)
        ->and(DB::table('sign_ins')->where('token_hash', hash('sha256', (string) $taken->signIn->token))->value('revoked_at'))->not->toBeNull()
        ->and($this->tryToSignIn(self::NEW_PASSWORD, $taken->recoveryCodes[0], self::FRITS)->token)->toBeNull()
        ->and($this->tryToSignIn(self::NEW_PASSWORD, $outcome->recoveryCodes[0], self::FRITS)->token)->not->toBeNull()
        // Installation rights stay, and the owner of an administration decides about the place in it.
        ->and(DB::table('installation_rights')->where('user_id', $frits->id)->count())->toBe(1);
    $this->ask($this->anna, ResumeMember::class, ['user' => $frits->id]);
    expect(($this->suspended)($frits))->toBe([$administrations[1]]);
});

it('replaces an old password and app without proof, and ends the links that this person made', function (): void {
    $made = $this->link();
    $token = $this->recoveryLink($this->anna);
    $passkey = new FakePasskey;
    $this->recover($token, [...$this->newPasskeyFor($token, $passkey), 'withoutProof' => true]);
    $row = $this->stored($this->anna);

    expect([$row->password, $row->totp_secret, $row->totp_confirmed_at])->toBe([null, null, null])->and($this->tryToSignIn()->token)->toBeNull()
        ->and($this->signInWithPasskey($passkey, $row->webauthn_handle)->token)->not->toBeNull();

    // Also after another owner lets her in again.
    $this->enroll($this->a, $this->eva, Role::Owner);
    $this->ask($this->eva, ResumeMember::class, ['user' => $this->anna->id]);
    expect($this->askOutside($this->guest(), OpenInvitation::class, ['token' => $made])->failure?->code)->toBe(LinkFailure::INVALID_LINK);
});

it('never takes a forgotten or blank proof for no proof', function (array $input, array $fields): void {
    $token = $this->recoveryLink($this->anna);
    $method = $this->newAppFor($token);

    ($this->expectNothingChanged)(function () use ($token, $method, $input, $fields): void {
        expect($this->recover($token, [...$method, ...$input])->failure)->toEqual(new LinkFailure(LinkFailure::INVALID_INPUT, null, $fields));
    });
    expect((int) DB::table('invitations')->value('proof_failures'))->toBe(0)->and(($this->open)($token)->failure)->toBeNull();
})->with([
    'nothing' => [[], ['proofKind' => 'required', 'proof' => 'required']],
    'blank' => [['proofKind' => 'password', 'proof' => ''], ['proof' => 'required']],
    'blank, with a no' => [['proofKind' => 'recovery_code', 'proof' => '', 'withoutProof' => '0'], ['proof' => 'required']],
    'no kind' => [['proof' => 'x'], ['proofKind' => 'required']],
    'both' => [['proofKind' => 'password', 'proof' => 'x', 'withoutProof' => true], ['withoutProof' => 'choose_one']],
    'a kind without proof' => [['proofKind' => 'password', 'withoutProof' => true], ['withoutProof' => 'choose_one']],
]);

it('changes nothing with a wrong proof, and ends the link after five', function (): void {
    $token = $this->recoveryLink($this->anna);
    $method = $this->newAppFor($token);
    $wrong = fn (string $kind): ?LinkFailure => $this->recover($token, [...$method, 'proofKind' => $kind, 'proof' => 'wrong'])->failure;

    ($this->expectNothingChanged)(function () use ($wrong): void {
        foreach (['password', 'recovery_code', 'recovery_code', 'password'] as $kind) {
            expect($wrong($kind))->toEqual(new LinkFailure(LinkFailure::INVALID_INPUT, null, ['proof' => 'invalid']));
        }

        expect($wrong('password')?->code)->toBe(LinkFailure::INVALID_LINK);
    });
    $log = $this->securityLog()->last();
    expect([$log->outcome, $log->subject_type, json_decode((string) $log->changes, true)])->toBe(['wrong_proof', 'invitation', ['is_revoked' => ['old' => false, 'new' => true]]])
        ->and(json_decode((string) DB::table('sign_in_brakes')->where('id', 'ip:link:192.0.2.1')->value('failures'), true))->toHaveCount(5)
        ->and($this->recover($token, [...$method, 'withoutProof' => true])->failure?->code)->toBe(LinkFailure::INVALID_LINK)
        ->and(($this->suspended)($this->anna))->toBe([]);
});

it('does not use the link up with a weak password or a wrong code of the new app', function (array $change, array $fields): void {
    $token = $this->recoveryLink($this->anna);
    $method = $this->newAppFor($token);

    ($this->expectNothingChanged)(function () use ($token, $method, $change, $fields): void {
        expect($this->recover($token, [...$method, 'withoutProof' => true, ...$change])->failure?->fields)->toBe($fields);
    });
    expect($this->recover($token, [...$method, 'withoutProof' => true])->failure)->toBeNull();
})->with([[['password' => 'short'], ['password' => 'too_short']], [['code' => '000000'], ['code' => 'invalid']]]);

it('stops a link when whoever made it or whoever it is for loses that', function (Closure $arrange) use ($invalid): void {
    $token = $this->recoveryLink($this->anna);
    $method = $this->newAppFor($token);
    $arrange->call($this);

    expect(($this->open)($token)->failure)->toEqual($invalid)->and($this->recover($token, [...$method, 'withoutProof' => true])->failure)->toEqual($invalid)
        ->and(($this->suspended)($this->anna))->toBe([]);
})->with([
    'right revoked, and given again' => [function (): void {
        $this->give($this->bram, InstallationRight::ManageInstallation);
        $this->askOutside($this->bram, RevokeRight::class, ['user' => $this->eva->id, 'right' => 'manage_installation']);
        $this->give($this->eva, InstallationRight::ManageInstallation);
    }],
    'right gone' => [fn (): int => DB::table('installation_rights')->delete()],
    'person blocked' => [fn (): int => DB::table('users')->where('id', $this->anna->id)->update(['blocked_at' => now()])],
]);

it('is no invitation, and an invitation is no recovery link', function () use ($invalid): void {
    $recovery = $this->recoveryLink($this->anna);
    $invitation = $this->link();
    $this->signedIn($this->anna);

    expect($this->askOutside($this->guest(), OpenInvitation::class, ['token' => $recovery])->failure)->toEqual($invalid)
        ->and($this->askOutside($this->anna, AcceptInvitation::class, ['token' => $recovery])->failure)->toEqual($invalid)
        ->and($this->askOutside($this->guest(), AcceptAsNew::class, ['token' => $recovery, 'name' => 'Frits', 'email' => self::FRITS])->failure)->toEqual($invalid)
        ->and(($this->open)($invitation)->failure)->toEqual($invalid);
});

it('lets a guest recover on the screen only, and gives no passkey where browsers have none', function (): void {
    $token = $this->recoveryLink($this->anna);
    expect($this->refusal(fn () => $this->askOutside($this->anna, OpenRecovery::class, ['token' => $token]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->askOutside($this->guest(), Recover::class, ['token' => $token], EntryPoint::Api))->refusal)->toBe(Refused::FORBIDDEN);

    config(['app.url' => 'https://192.0.2.1']);
    expect($this->refusal(fn () => $this->newPasskeyFor($token))->refusal)->toBe(StartPasskey::UNAVAILABLE);
});

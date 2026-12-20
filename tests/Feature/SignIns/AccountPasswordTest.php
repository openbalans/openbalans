<?php

declare(strict_types=1);

use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Account\AccountOverview;
use Openbalans\Platform\Actions\Account\AccountRefusal;
use Openbalans\Platform\Actions\Account\ChangePassword;
use Openbalans\Platform\Actions\Account\NewRecoveryCodes;
use Openbalans\Platform\Actions\Account\PasskeySummary;
use Openbalans\Platform\Actions\Account\RemovePasskey;
use Openbalans\Platform\Actions\Account\RemovePassword;
use Openbalans\Platform\Actions\Account\RenewRecoveryCodes;
use Openbalans\Platform\Actions\Account\SetApp;
use Openbalans\Platform\Actions\Account\StartOwnApp;
use Openbalans\Platform\Actions\Account\StartOwnPasskey;
use Openbalans\Platform\Actions\Account\ViewAccount;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\SignIns\AppQuestion;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Models\RecoveryCode;
use Openbalans\Platform\Runner\Definition;
use Openbalans\Platform\SignIns\NewMethods;
use Openbalans\Platform\SignIns\RecoveryCodes;
use Openbalans\Platform\SignIns\SetupFor;
use Tests\Support\Actions\ActionClasses;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\SignIns\FakePasskey;
use Tests\Support\SignIns\ManagesAccount;

pest()->use(ManagesAccount::class);

beforeEach(function (): void {
    $this->setUpAccount();
    $this->expectRefused = function (string $refusal, array $fields, string $action, array $input = []): void {
        $before = $this->stored($this->anna);
        $refused = $this->refusal(fn (): mixed => $this->change($action, $input));

        expect([$refused->refusal, $refused->fields])->toBe([$refusal, $fields])->and($this->stored($this->anna))->toEqual($before);
        $this->expectSignInsUnchanged();
    };
    $this->lastChanges = function (): array {
        $entry = $this->securityLog()->last();

        return [$entry->kind, $entry->action, $entry->subject_type, json_decode((string) $entry->changes, true), $entry->delete_after];
    };
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $anna = new Requester(RequesterKind::User, (string) $this->anna->id);
    $phone = new FakePasskey()->belongsTo($this->anna);
    $app = $this->newApp();
    // A job has no visitor, so it gets one here to compare the rest.
    Event::listen(JobProcessing::class, fn () => $this->visit($this->current));
    $done = new SignInOutcome('', null, null);

    SameEverywhere::prove(ViewAccount::class, [], new AccountOverview(true, null, '2026-12-19T12:00:00Z', [new PasskeySummary($phone->id, 'Invented phone', '2026-12-19T12:00:00Z', null)], 0), requester: $anna);
    SameEverywhere::prove(ChangePassword::class, ['password' => self::NEW_PASSWORD], $done, generated: ['token'], requester: $anna);
    SameEverywhere::prove(StartOwnApp::class, [], new AppQuestion('', '', ''), generated: ['secret', 'url', 'sealedSecret'], requester: $anna);
    SameEverywhere::prove(SetApp::class, $app, $done, generated: ['token'], requester: $anna);
    SameEverywhere::prove(RemovePassword::class, [], $done, generated: ['token'], requester: $anna);
    SameEverywhere::prove(RenewRecoveryCodes::class, [], new NewRecoveryCodes([], $done), generated: ['recoveryCodes', 'signIn'], requester: $anna);
});

it('asks for a fresh sign-in, and for a confirmation where something changes (SEC-3)', function (): void {
    $needs = [];

    foreach (ActionClasses::in(ActionClasses::directories(base_path())) as $action) {
        $operation = Definition::of($action)->operation;

        if (str_starts_with($operation->name, 'account.')) {
            $needs[$operation->name] = [$operation->needsFreshSignIn, $operation->needsConfirmation];
        }
    }

    ksort($needs);
    expect($needs)->toBe([
        'account.add_passkey' => [true, true], 'account.change_password' => [true, true], 'account.remove_passkey' => [true, true], 'account.remove_password' => [true, true],
        'account.rename_passkey' => [true, false], 'account.renew_recovery_codes' => [true, true], 'account.set_app' => [true, true],
        'account.start_app' => [true, false], 'account.start_passkey' => [true, false], 'account.view' => [false, false],
    ]);
});

it('shows the own methods only, without secrets', function (): void {
    $this->travel(1)->hours();
    $this->visit($this->signedIn($this->anna));
    $row = new FakePasskey()->belongsTo($this->anna);
    $row->update(['last_used_at' => now()]);
    new FakePasskey()->belongsTo($this->bram);
    app(RecoveryCodes::class)->renew($this->anna->id);
    app(RecoveryCodes::class)->renew($this->bram->id);
    RecoveryCode::query()->where('user_id', $this->anna->id)->firstOrFail()->update(['used_at' => now()]);

    expect($this->change(ViewAccount::class))->toEqual(new AccountOverview(true, null, '2026-12-19T12:00:00Z', [new PasskeySummary($row->id, 'Invented phone', '2026-12-19T13:00:00Z', '2026-12-19T13:00:00Z')], 9));
    $this->onlyPasskey($this->anna, new FakePasskey);
    expect($this->change(ViewAccount::class)->hasPassword)->toBeFalse();
});

it('changes the password, and ends every other sign-in', function (): void {
    $ofBram = $this->signedIn($this->bram);
    $this->visit($this->current);
    $this->travel(1)->minutes();
    $outcome = $this->change(ChangePassword::class, ['password' => self::NEW_PASSWORD]);

    $this->expectOnlyThisSignIn($outcome->token);
    expect(($this->lastChanges)())->toBe(['access', 'account.change_password', 'user', ['has_new_password' => ['old' => false, 'new' => true]], null])
        ->and(DB::table('sign_ins')->where('id', $ofBram->id)->value('revoked_at'))->toBeNull()
        ->and($this->tryToSignIn()->token)->toBeNull();
    $this->travel(1)->minutes();
    expect($this->tryToSignIn(self::NEW_PASSWORD)->token)->not->toBeNull();
});

it('refuses a weak password at its field, with the own name and address as forbidden words', function (string $password, string $problem): void {
    $this->anna->forceFill(['name' => 'Anna van der Voorbeeld'])->save();

    ($this->expectRefused)(Refused::INVALID_INPUT, ['password' => $problem], ChangePassword::class, ['password' => $password]);
})->with([['short', 'too_short'], ['annavandervoorbeeld', 'forbidden_word'], ['anna@example.org', 'forbidden_word']]);

it('does not make half a method of a password alone', function (): void {
    $this->onlyPasskey($this->anna, new FakePasskey);

    ($this->expectRefused)(AccountRefusal::NO_PASSWORD, [], ChangePassword::class, ['password' => self::NEW_PASSWORD]);
    ($this->expectRefused)(AccountRefusal::NO_PASSWORD, [], RemovePassword::class);
    ($this->expectRefused)(Refused::INVALID_INPUT, ['password' => 'required'], StartOwnApp::class);
    ($this->expectRefused)(Refused::INVALID_INPUT, ['password' => 'too_short'], StartOwnApp::class, ['password' => 'short']);
    $app = $this->newApp(self::PASSWORD);
    ($this->expectRefused)(Refused::INVALID_INPUT, ['password' => 'required'], SetApp::class, ['appSecret' => $app['appSecret'], 'code' => $app['code']]);
    ($this->expectRefused)(Refused::INVALID_INPUT, ['password' => 'too_short'], SetApp::class, [...$app, 'password' => 'short']);
});

it('gives somebody with a passkey a password and an app at once', function (): void {
    $this->onlyPasskey($this->anna, new FakePasskey);
    $input = $this->newApp(self::NEW_PASSWORD, $secret);
    $outcome = $this->change(SetApp::class, $input);

    $this->expectOnlyThisSignIn($outcome->token);
    expect(($this->lastChanges)()[3])->toBe(['has_new_app' => ['old' => false, 'new' => true], 'has_password' => ['old' => false, 'new' => true]]);
    $this->travel(30)->seconds();
    expect($this->tryToSignIn(self::NEW_PASSWORD, $this->code(secret: $secret))->token)->not->toBeNull();
});

it('keeps the old app until the new one gave a right code', function (): void {
    $input = $this->newApp(secret: $secret);
    ($this->expectRefused)(Refused::INVALID_INPUT, ['code' => 'invalid'], SetApp::class, [...$input, 'code' => '000000']);
    $this->anna->forceFill(['code_failures' => 10])->save();

    $this->expectOnlyThisSignIn($this->change(SetApp::class, $input)->token);
    expect(($this->lastChanges)())->toBe(['access', 'account.set_app', 'user', ['has_new_app' => ['old' => false, 'new' => true]], null])
        ->and((int) $this->stored($this->anna)->code_failures)->toBe(0)
        // The code that proved the new app was used with that.
        ->and($this->tryToSignIn(code: $input['code'])->token)->toBeNull();
    $this->travel(30)->seconds();
    expect($this->tryToSignIn()->token)->toBeNull()->and($this->tryToSignIn(code: $this->code(secret: $secret))->token)->not->toBeNull();
});

it('takes no password with an app for somebody who has one', function (): void {
    ($this->expectRefused)(Refused::INVALID_INPUT, ['password' => 'not_needed'], StartOwnApp::class, ['password' => self::NEW_PASSWORD]);
    ($this->expectRefused)(Refused::INVALID_INPUT, ['password' => 'not_needed'], SetApp::class, [...$this->newApp(), 'password' => self::NEW_PASSWORD]);
});

it('takes the app secret of this person only, and not too late', function (Closure $for, int $minutes): void {
    $app = app(NewMethods::class)->startApp($for->call($this), 'Anna', 'anna@example.org', self::PASSWORD);
    $this->travel($minutes)->minutes();
    DB::table('sign_ins')->update(['confirmed_at' => now(), 'last_seen_at' => now()]);

    ($this->expectRefused)(Refused::INVALID_INPUT, ['appSecret' => 'expired'], SetApp::class, ['appSecret' => $app->sealedSecret, 'code' => $this->code(secret: $app->secret)]);
})->with([
    'of another' => [fn (): SetupFor => SetupFor::user($this->bram->id), 0],
    'of a link' => [fn (): SetupFor => SetupFor::link((string) $this->anna->id), 0],
    'too late' => [fn (): SetupFor => SetupFor::user($this->anna->id), 60],
]);

it('removes password and app together, when a passkey is left', function (): void {
    ($this->expectRefused)(AccountRefusal::LAST_METHOD, [], RemovePassword::class);
    new FakePasskey()->belongsTo($this->bram);
    ($this->expectRefused)(AccountRefusal::LAST_METHOD, [], RemovePassword::class);
    new FakePasskey()->belongsTo($this->anna);
    $this->anna->forceFill(['password_failures' => 5, 'code_failures' => 5, 'password_wait_until' => now()->addMinutes(15)])->save();

    $this->expectOnlyThisSignIn($this->change(RemovePassword::class)->token);
    $row = $this->stored($this->anna);
    expect([$row->password, $row->totp_secret, $row->totp_confirmed_at, $row->totp_last_window, $row->password_wait_until])->toBe([null, null, null, null, null])
        ->and([(int) $row->password_failures, (int) $row->code_failures])->toBe([0, 0])
        ->and(($this->lastChanges)())->toBe(['access', 'account.remove_password', 'user', ['has_password' => ['old' => true, 'new' => false]], null])
        ->and($this->tryToSignIn()->token)->toBeNull();
});

it('does not count a method that cannot sign in here (SEC-1)', function (): void {
    $passkey = new FakePasskey()->belongsTo($this->anna);
    config(['app.url' => 'https://192.0.2.10']);
    ($this->expectRefused)(AccountRefusal::LAST_METHOD, [], RemovePassword::class);

    // An app secret whose key is gone.
    config(['app.url' => 'http://localhost']);
    DB::table('users')->where('id', $this->anna->id)->update(['totp_secret' => 'damaged']);
    ($this->expectRefused)(AccountRefusal::LAST_METHOD, [], RemovePasskey::class, ['passkey' => $passkey->id]);
    expect($this->change(ViewAccount::class)->hasPassword)->toBeFalse()->and($this->setApp(self::NEW_PASSWORD)->token)->not->toBeNull();
});

it('does not count a password that wrong codes closed, but lets a new app open it again (SEC-1)', function (): void {
    $passkey = new FakePasskey()->belongsTo($this->anna);
    $this->anna->forceFill(['code_failures' => 10])->save();

    ($this->expectRefused)(AccountRefusal::LAST_METHOD, [], RemovePasskey::class, ['passkey' => $passkey->id]);
    $this->setApp();
    expect($this->change(RemovePasskey::class, ['passkey' => $passkey->id])->token)->not->toBeNull();
});

it('keeps only what changes access in the log without an end date', function (string $action): void {
    $this->change($action);

    expect($this->securityLog()->last()->action)->toStartWith('account.start_')->and(substr((string) $this->securityLog()->last()->delete_after, 0, 10))->toBe('2027-12-19')
        ->and($this->securityLog()->last()->outcome)->toBe('asked');
})->with([StartOwnApp::class, StartOwnPasskey::class]);

it('shows when the password and the app were last set, because nobody gets a message (ASVS 6.3.7)', function (): void {
    $dates = function (): array {
        $account = $this->change(ViewAccount::class);

        return [$account->passwordSetAt, $account->appSetAt];
    };
    expect($dates())->toBe([null, '2026-12-19T12:00:00Z']);
    $this->travel(1)->minutes();
    $this->change(ChangePassword::class, ['password' => self::NEW_PASSWORD]);
    expect($dates())->toBe(['2026-12-19T12:01:00Z', '2026-12-19T12:00:00Z']);
    $this->travel(1)->minutes();
    $this->setApp();
    expect($dates())->toBe(['2026-12-19T12:01:00Z', '2026-12-19T12:02:00Z']);
    new FakePasskey()->belongsTo($this->anna);
    $this->change(RemovePassword::class);
    expect($dates())->toBe([null, null]);
    $this->setApp(self::NEW_PASSWORD);
    expect($dates())->toBe(['2026-12-19T12:02:00Z', '2026-12-19T12:02:00Z']);
});

it('replaces the recovery codes', function (): void {
    $old = app(RecoveryCodes::class)->renew($this->anna->id);
    $outcome = $this->change(RenewRecoveryCodes::class);

    $this->expectOnlyThisSignIn($outcome->signIn->token);
    expect($outcome->recoveryCodes)->toHaveCount(10)->and(array_intersect($old, $outcome->recoveryCodes))->toBe([])
        ->and(($this->lastChanges)())->toBe(['access', 'account.renew_recovery_codes', 'user', ['has_new_recovery_codes' => ['old' => false, 'new' => true]], null])
        ->and($this->tryToSignIn(code: $old[0])->token)->toBeNull()->and($this->tryToSignIn(code: $outcome->recoveryCodes[0])->token)->not->toBeNull();
});

it('needs a sign-in of this person, and changes nothing without one', function (): void {
    $this->visit($this->signedIn($this->bram));
    $this->signInFreshly();

    expect($this->refusal(fn (): mixed => $this->change(ChangePassword::class, ['password' => self::NEW_PASSWORD]))->refusal)->toBe(Refused::NOT_FOUND)
        ->and($this->tryToSignIn()->token)->not->toBeNull();
});

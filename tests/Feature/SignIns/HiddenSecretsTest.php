<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Platform\Actions\Account\AddPasskey;
use Openbalans\Platform\Actions\Account\ChangePassword;
use Openbalans\Platform\Actions\Account\RemovePasskey;
use Openbalans\Platform\Actions\Account\RemovePassword;
use Openbalans\Platform\Actions\Account\RenamePasskey;
use Openbalans\Platform\Actions\Account\RenewRecoveryCodes;
use Openbalans\Platform\Actions\Account\SetApp;
use Openbalans\Platform\Actions\Account\StartOwnApp;
use Openbalans\Platform\Actions\Account\StartOwnPasskey;
use Openbalans\Platform\Actions\Account\ViewAccount;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Invitations\AcceptAsNew;
use Openbalans\Platform\Actions\Invitations\AcceptInvitation;
use Openbalans\Platform\Actions\Invitations\OpenInvitation;
use Openbalans\Platform\Actions\Invitations\StartAppForLink;
use Openbalans\Platform\Actions\Invitations\StartPasskeyForLink;
use Openbalans\Platform\Actions\Members\ListMembers;
use Openbalans\Platform\Actions\SignIns\ConfirmSignIn;
use Openbalans\Platform\Actions\SignIns\ConfirmWithPasskey;
use Openbalans\Platform\Actions\SignIns\ListSignIns;
use Openbalans\Platform\Actions\SignIns\SignInWithPassword;
use Openbalans\Platform\Actions\SignIns\SignOut;
use Openbalans\Platform\Actions\SignIns\StartPasskeyConfirmation;
use Openbalans\Platform\Actions\Users\BlockUser;
use Openbalans\Platform\Actions\Users\CreateRecoveryLink;
use Openbalans\Platform\Actions\Users\ListUsers;
use Openbalans\Platform\Actions\Users\OpenRecovery;
use Openbalans\Platform\Actions\Users\PreviewRecovery;
use Openbalans\Platform\Actions\Users\Recover;
use Openbalans\Platform\Actions\Users\StartRecovery;
use Openbalans\Platform\Actions\Users\StartRecoveryApp;
use Openbalans\Platform\Actions\Users\StartRecoveryPasskey;
use Openbalans\Platform\Actions\Users\UnblockUser;
use Openbalans\Platform\Models\RecoveryCode;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\PlatformServiceProvider;
use Openbalans\Platform\SignIns\RecoveryCodes;
use Tests\Support\SignIns\FakePasskey;
use Tests\Support\SignIns\RecoversAccounts;

pest()->use(RecoversAccounts::class);

/** What a log, or an error page for developers, can show of an exception: text and lists, not what is inside an object. Without the calls of the tests. */
function visibleText(mixed $value): string
{
    return match (true) {
        is_array($value) => implode("\n", array_map(fn (mixed $key, mixed $item): string => $key.' '.visibleText($item), array_keys($value), $value)),
        $value instanceof Throwable => $value."\n".visibleText(array_filter($value->getTrace(), fn (array $frame): bool => preg_match('/^(P\\\\)?Tests\\\\/', $frame['class'] ?? '') !== 1))."\n".($value->getPrevious() instanceof Throwable ? visibleText($value->getPrevious()) : ''),
        is_object($value) => $value::class,
        default => (string) json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    };
}

beforeEach(function (): void {
    ini_set('zend.exception_ignore_args', '0');
    $this->setUpInvitations();
    $this->seen = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event): void {
        $this->seen[] = visibleText([$event->message, $event->context]);
    });
    $this->try = function (Closure $call): mixed {
        try {
            return $call();
        } catch (Throwable $exception) {
            $this->seen[] = visibleText($exception);
            report($exception);
        }

        return null;
    };
    $this->expectHidden = function (array $secrets, string $stored): void {
        $text = implode("\n", $this->seen);
        $logged = json_encode([DB::table('security_log')->get(), DB::table('action_log')->get()], JSON_UNESCAPED_SLASHES);

        foreach ($secrets as $secret) {
            expect(str_contains($text, (string) $secret))->toBeFalse("An exception or log message holds {$secret}.")
                ->and(str_contains((string) $logged, (string) $secret))->toBeFalse("The security log holds {$secret}.")
                ->and(str_contains($stored, (string) $secret))->toBeFalse("The database holds {$secret} readable.");
        }
    };
});

it('keeps every secret out of logs, messages and exceptions (example 30)', function (): void {
    $try = $this->try;
    $secrets = [self::PASSWORD, self::SECRET, $this->code(), 'another-secret', '424242', 'mistyped-secret', 'anna@example.org', 'bram@example.org'];
    $input = ['email' => 'anna@example.org', 'password' => 'another-secret', 'code' => '424242'];
    $signIn = fn (array $other): mixed => $try(fn () => $this->askOutside($this->guest(), SignInWithPassword::class, [...$input, ...$other]));
    $confirm = fn (array $other): mixed => $try(fn () => $this->askOutside($this->anna, ConfirmSignIn::class, ['password' => 'another-secret', 'code' => '424242', ...$other]));

    // Wrong, unknown, refused, accepted, and failing halfway.
    $signIn([]);
    $signIn(['email' => 'mistyped-secret']);
    $signIn(['password' => str_repeat('another-secret', 20)]);
    $signIn(['code' => ['424242']]);
    $signIn(['mistyped' => 'mistyped-secret']);
    $secrets[] = (string) $signIn(['password' => self::PASSWORD, 'code' => $this->code()])->token;
    $this->signedIn($this->anna);
    $confirm([]);
    $this->travel(30)->seconds();
    $secrets[] = $this->code();
    $secrets[] = (string) $confirm(['password' => self::PASSWORD, 'code' => $this->code()])->token;
    $try(fn () => $this->askOutside($this->anna, ListSignIns::class));
    $try(fn () => $this->ask($this->anna, ListMembers::class));
    $this->travel(30)->seconds();
    $secrets[] = $this->code();
    SecurityEvent::creating(fn (SecurityEvent $event) => $event->setAttribute('action', null));
    $signIn(['password' => self::PASSWORD, 'code' => $this->code()]);
    $confirm(['password' => self::PASSWORD, 'code' => $this->code()]);
    SecurityEvent::flushEventListeners();
    User::retrieved(fn (): never => throw new RuntimeException('Failed on purpose.'));
    $signIn([]);
    $confirm([]);
    Event::forget('eloquent.retrieved: '.User::class);
    $this->giveMethod($this->bram, ['totp_secret' => $secrets[] = 'JBSWY3DP']);
    $signIn(['email' => 'bram@example.org']);
    config(['hashing.argon.memory' => 'none']);
    $signIn(['email' => 'mistyped-secret']);
    $try(fn () => $this->askOutside($this->anna, SignOut::class));

    $stored = json_encode([DB::table('users')->get(['password', 'totp_secret']), DB::table('sign_ins')->get(), DB::table('sign_in_brakes')->get()], JSON_UNESCAPED_SLASHES);

    expect(implode("\n", $this->seen))->toContain('Failed on purpose')->toContain('SignInWithPassword')->and(DB::table('security_log')->count())->toBeGreaterThan(8);
    ($this->expectHidden)($secrets, $stored);
});

it('keeps every secret of a link and a new method out too (example 30)', function (): void {
    $token = $this->link();
    $input = $this->withApp($token);
    $passkey = $this->withPasskey($token, passkey: new FakePasskey);
    $forBram = $this->link('user', 'bram@example.org');
    $this->signedIn($this->bram);
    $codes = app(RecoveryCodes::class)->renew($this->anna->id);
    $guest = fn (string $action, array $values): mixed => ($this->try)(fn () => $this->askOutside($this->guest(), $action, $values));
    $secrets = [$token, $forBram, self::PASSWORD, self::FRITS, 'bram@example.org', 'mistyped-secret', '424242', $input['appSecret'], $input['code'], json_decode(Crypt::decryptString($input['appSecret']), true)['secret'], $passkey['passkey'], ...$codes];
    $everything = function (array $change = []) use ($guest, $input, $passkey, $token, $forBram): void {
        $guest(OpenInvitation::class, ['token' => $change['token'] ?? $token]);
        $guest(StartAppForLink::class, [...array_intersect_key($input, ['token' => 1, 'name' => 1, 'email' => 1, 'password' => 1]), ...$change]);
        $guest(StartPasskeyForLink::class, [...array_intersect_key($input, ['token' => 1, 'name' => 1, 'email' => 1]), ...array_diff_key($change, ['password' => 1])]);
        $guest(AcceptAsNew::class, [...$input, 'code' => '424242', ...$change]);
        $guest(AcceptAsNew::class, [...$passkey, ...array_diff_key($change, ['password' => 1])]);
        ($this->try)(fn () => $this->askOutside($this->bram, AcceptInvitation::class, ['token' => $change['token'] ?? $forBram]));
    };

    // Refused, wrong, failing at the database, the log and halfway, and then accepted.
    $everything(['mistyped' => 'mistyped-secret']);
    $everything(['token' => 'mistyped-secret', 'password' => 'mistyped-secret']);
    $everything(['email' => 'mistyped-secret']);
    DB::table('sign_in_brakes')->delete();
    User::saving(fn (): never => throw new RuntimeException('Failed on purpose.'));
    $guest(AcceptAsNew::class, $input);
    Event::forget('eloquent.saving: '.User::class);
    SecurityEvent::creating(fn (SecurityEvent $event) => $event->setAttribute('action', null));
    $everything();
    $guest(AcceptAsNew::class, $input);
    SecurityEvent::flushEventListeners();
    DB::table('sign_in_brakes')->delete();
    RecoveryCode::creating(fn (): never => throw new RuntimeException('Failed at the last step.'));
    $guest(AcceptAsNew::class, $input);
    RecoveryCode::flushEventListeners();
    expect(DB::table('users')->where('email', self::FRITS)->exists())->toBeFalse();
    $accepted = $guest(AcceptAsNew::class, $input);
    array_push($secrets, $accepted->signIn->token, ...$accepted->recoveryCodes);
    ($this->try)(fn () => $this->askOutside($this->bram, AcceptInvitation::class, ['token' => $forBram]));
    expect($this->tryToSignIn(code: $codes[0])->token)->not->toBeNull();

    $stored = json_encode([DB::table('users')->get(['password', 'totp_secret']), ...array_map(fn (string $table): mixed => DB::table($table)->get(), ['sign_ins', 'sign_in_brakes', 'passkeys', 'passkey_challenges', 'recovery_codes'])], JSON_UNESCAPED_SLASHES);
    expect(implode("\n", $this->seen))->toContain('Failed on purpose')->toContain('AcceptAsNew')->toContain('Failed at the last step');
    ($this->expectHidden)($secrets, $stored);
});

it('keeps every secret of the own account out too (example 30)', function (): void {
    $this->signedIn($this->anna);
    $ask = fn (string $action, array $values = []): mixed => ($this->try)(fn () => $this->askOutside($this->anna, $action, $values));
    $phone = new FakePasskey;
    $row = $phone->belongsTo($this->anna);
    $new = 'another invented horse';
    $app = $ask(StartOwnApp::class);
    $added = new FakePasskey()->register($ask(StartOwnPasskey::class)->options);
    $answer = $phone->answer($ask(StartPasskeyConfirmation::class)->options);
    $setApp = ['appSecret' => $app->sealedSecret, 'code' => $this->code(secret: $app->secret)];
    $secrets = [self::PASSWORD, $new, 'mistyped-secret', '424242', 'anna@example.org', $app->secret, $app->sealedSecret, $setApp['code'], $added, $answer];
    $tokens = [];
    $everything = function () use ($ask, $setApp, $new, $added, $answer, $row, &$secrets, &$tokens): void {
        $tokens[] = $ask(ChangePassword::class, ['password' => $new])?->token;
        $tokens[] = $ask(SetApp::class, $setApp)?->token;
        $tokens[] = $ask(AddPasskey::class, ['name' => 'Work phone', 'passkey' => $added])?->signIn->token;
        $codes = $ask(RenewRecoveryCodes::class);
        array_push($secrets, ...$codes->recoveryCodes ?? []);
        $tokens[] = $codes?->signIn->token;
        $tokens[] = $ask(ConfirmWithPasskey::class, ['answer' => $answer])?->token;
        $ask(RenamePasskey::class, ['passkey' => $row->id, 'name' => 'Old phone']);
        $ask(ViewAccount::class);
        $tokens[] = $ask(RemovePassword::class)?->token;
        $tokens[] = $ask(RemovePasskey::class, ['passkey' => $row->id])?->token;
    };

    // Refused, wrong, failing at the database and the log, and then accepted.
    $ask(ChangePassword::class, ['password' => 'mistyped-secret', 'mistyped' => 'mistyped-secret']);
    $ask(ChangePassword::class, ['password' => '424242']);
    $ask(StartOwnApp::class, ['password' => 'mistyped-secret']);
    $ask(SetApp::class, [...$setApp, 'code' => '424242']);
    $ask(SetApp::class, [...$setApp, 'appSecret' => 'mistyped-secret', 'password' => 'mistyped-secret']);
    $ask(AddPasskey::class, ['name' => 'Work phone', 'passkey' => 'mistyped-secret']);
    $ask(ConfirmWithPasskey::class, ['answer' => 'mistyped-secret']);
    User::updating(fn (): never => throw new RuntimeException('Failed on purpose.'));
    $ask(ChangePassword::class, ['password' => $new]);
    $ask(SetApp::class, $setApp);
    Event::forget('eloquent.updating: '.User::class);
    SecurityEvent::creating(fn (SecurityEvent $event) => $event->setAttribute('action', null));
    $everything();
    SecurityEvent::flushEventListeners();
    expect(array_filter($tokens))->toBe([]);
    $everything();
    expect(array_filter($tokens))->toHaveCount(7);

    $stored = json_encode([DB::table('users')->get(['password', 'totp_secret']), ...array_map(fn (string $table): mixed => DB::table($table)->get(), ['sign_ins', 'sign_in_brakes', 'passkeys', 'passkey_challenges', 'recovery_codes'])], JSON_UNESCAPED_SLASHES);
    expect(implode("\n", $this->seen))->toContain('Failed on purpose')->toContain('ChangePassword')->toContain('SetApp');
    ($this->expectHidden)([...$secrets, ...array_filter($tokens)], $stored);
});

it('keeps every secret of a recovery out too (example 30)', function (): void {
    $eva = fn (string $action, array $values): mixed => ($this->try)(fn () => $this->askOutside($this->eva, $action, $values));
    $server = fn (string $action, array $values): mixed => ($this->try)(fn () => $this->askOutside($this->command(), $action, $values, EntryPoint::Command, 'Invented'));
    $guest = fn (string $action, array $values): mixed => ($this->try)(fn () => $this->askOutside($this->guest(), $action, $values));
    $first = $server(StartRecovery::class, ['email' => 'anna@example.org', 'user' => $this->anna->id])->token;
    $token = $eva(CreateRecoveryLink::class, ['user' => $this->anna->id])->token;
    $codes = app(RecoveryCodes::class)->renew($this->anna->id);
    $method = $this->newAppFor($token);
    $passkey = $this->newPasskeyFor($token);
    $secrets = [$first, $token, self::PASSWORD, self::NEW_PASSWORD, self::SECRET, 'anna@example.org', 'bram@example.org', 'mistyped-secret', '424242', ...array_values($method), ...array_values($passkey), ...$codes];
    $input = ['token' => $token, ...$method, 'proofKind' => 'recovery_code', 'proof' => $codes[0]];

    // Refused, wrong, failing at the database and the log, and then accepted.
    $server(PreviewRecovery::class, ['email' => 'anna@example.org']);
    $server(StartRecovery::class, ['email' => 'bram@example.org', 'user' => $this->anna->id]);
    $guest(OpenRecovery::class, ['token' => 'mistyped-secret']);
    $guest(StartRecoveryApp::class, ['token' => $token, 'password' => '424242']);
    $guest(StartRecoveryPasskey::class, ['token' => $token, 'mistyped' => 'mistyped-secret']);
    $guest(Recover::class, [...$input, 'proof' => 'mistyped-secret']);
    $guest(Recover::class, [...$input, 'proofKind' => 'mistyped-secret']);
    $guest(Recover::class, [...$input, 'proofKind' => 'password', 'proof' => '424242']);
    RecoveryCode::creating(fn (): never => throw new RuntimeException('Failed at the last step.'));
    $guest(Recover::class, $input);
    RecoveryCode::flushEventListeners();
    SecurityEvent::creating(fn (SecurityEvent $event) => $event->setAttribute('action', null));
    $guest(Recover::class, $input);
    SecurityEvent::flushEventListeners();
    $guest(OpenRecovery::class, ['token' => $token]);
    $recovered = $guest(Recover::class, $input);
    expect($recovered->failure)->toBeNull();
    array_push($secrets, $recovered->signIn->token, ...$recovered->recoveryCodes);
    $eva(ListUsers::class, []);
    $eva(BlockUser::class, ['user' => $this->anna->id]);
    $eva(UnblockUser::class, ['user' => $this->anna->id]);

    $stored = json_encode([DB::table('users')->get(['password', 'totp_secret']), ...array_map(fn (string $table): mixed => DB::table($table)->get(), ['invitations', 'sign_ins', 'sign_in_brakes', 'passkeys', 'passkey_challenges', 'recovery_codes'])], JSON_UNESCAPED_SLASHES);
    expect(implode("\n", $this->seen))->toContain('Failed at the last step')->toContain('Recover');
    ($this->expectHidden)($secrets, $stored);
});

it('keeps arguments out of stack traces, so a query does not show what it looked for (SEC-12)', function (): void {
    ini_set('zend.exception_ignore_args', '0');
    new PlatformServiceProvider(app())->register();

    expect(ini_get('zend.exception_ignore_args'))->toBe('1');
});

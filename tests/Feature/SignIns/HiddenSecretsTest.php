<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Platform\Actions\Members\ListMembers;
use Openbalans\Platform\Actions\SignIns\ConfirmSignIn;
use Openbalans\Platform\Actions\SignIns\ListSignIns;
use Openbalans\Platform\Actions\SignIns\SignInWithPassword;
use Openbalans\Platform\Actions\SignIns\SignOut;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\PlatformServiceProvider;
use Tests\Support\SignIns\HasSignIns;

pest()->use(HasSignIns::class);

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

it('keeps every secret out of logs, messages and exceptions (example 30)', function (): void {
    ini_set('zend.exception_ignore_args', '0');
    $this->setUpSignIns();
    $seen = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$seen): void {
        $seen[] = visibleText([$event->message, $event->context]);
    });
    $try = function (Closure $call) use (&$seen): mixed {
        try {
            return $call();
        } catch (Throwable $exception) {
            $seen[] = visibleText($exception);
            report($exception);
        }

        return null;
    };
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
    User::flushEventListeners();
    $this->giveMethod($this->bram, ['totp_secret' => $secrets[] = 'JBSWY3DP']);
    $signIn(['email' => 'bram@example.org']);
    config(['hashing.argon.memory' => 'none']);
    $signIn(['email' => 'mistyped-secret']);
    $try(fn () => $this->askOutside($this->anna, SignOut::class));

    $logged = json_encode([DB::table('security_log')->get(), DB::table('action_log')->get()], JSON_UNESCAPED_SLASHES);
    $stored = json_encode([DB::table('users')->get(['password', 'totp_secret']), DB::table('sign_ins')->get(), DB::table('sign_in_brakes')->get()], JSON_UNESCAPED_SLASHES);
    $text = implode("\n", $seen);

    expect($text)->toContain('Failed on purpose')->toContain('SignInWithPassword')->and(DB::table('security_log')->count())->toBeGreaterThan(8);

    foreach ($secrets as $secret) {
        expect(str_contains($text, $secret))->toBeFalse("An exception or log message holds {$secret}.")
            ->and(str_contains($logged, $secret))->toBeFalse("The security log holds {$secret}.")
            ->and(str_contains($stored, $secret))->toBeFalse("The database holds {$secret} readable.");
    }
});

it('keeps arguments out of stack traces, so a query does not show what it looked for (SEC-12)', function (): void {
    ini_set('zend.exception_ignore_args', '0');
    new PlatformServiceProvider(app())->register();

    expect(ini_get('zend.exception_ignore_args'))->toBe('1');
});

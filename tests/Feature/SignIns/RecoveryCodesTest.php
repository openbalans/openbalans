<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Platform\Actions\SignIns\ConfirmSignIn;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\SignIns\RecoveryCodes;
use Tests\Support\SignIns\HasSignIns;

pest()->use(HasSignIns::class);

beforeEach(function (): void {
    $this->setUpSignIns();
    $this->codes = app(RecoveryCodes::class)->renew($this->anna->id);
    $this->left = fn (): int => DB::table('recovery_codes')->where('user_id', $this->anna->id)->whereNull('used_at')->count();
});

it('makes ten codes of 120 bits that are easy to read, and stores only their hashes', function (): void {
    expect($this->codes)->toHaveCount(10)->and(array_unique($this->codes))->toHaveCount(10)
        ->and(preg_grep('/^([0-9A-HJKMNP-TV-Z]{4}-){5}[0-9A-HJKMNP-TV-Z]{4}$/D', $this->codes))->toHaveCount(10)
        ->and(DB::table('recovery_codes')->pluck('code_hash')->sort()->values()->all())->toBe(collect($this->codes)->map(fn (string $code): string => hash('sha256', str_replace('-', '', $code)))->sort()->values()->all());
});

it('only removes codes when there are any, so two new people do not wait for each other', function (): void {
    $removals = 0;
    DB::listen(function (QueryExecuted $query) use (&$removals): void {
        $removals += str_starts_with($query->sql, 'delete') ? 1 : 0;
    });
    app(RecoveryCodes::class)->renew($this->bram->id);
    expect($removals)->toBe(0);

    app(RecoveryCodes::class)->renew($this->bram->id);
    expect($removals)->toBe(1)->and(DB::table('recovery_codes')->where('user_id', $this->bram->id)->count())->toBe(10);
});

it('replaces every earlier code of this person only', function (): void {
    $ofBram = app(RecoveryCodes::class)->renew($this->bram->id);
    $new = app(RecoveryCodes::class)->renew($this->anna->id);

    expect($this->tryToSignIn(code: $this->codes[0])->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->tryToSignIn(code: $new[0])->token)->not->toBeNull()
        ->and($this->tryToSignIn(code: $ofBram[0], email: 'bram@example.org')->token)->not->toBeNull();
});

it('takes a code instead of the app, once (example 25)', function (): void {
    expect($this->tryToSignIn(code: $this->codes[0])->token)->not->toBeNull()
        ->and(json_decode((string) $this->securityLog()->sole()->changes, true))->toBe(['used_recovery_code' => ['old' => false, 'new' => true]])
        ->and($this->tryToSignIn(code: $this->codes[0])->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->securityLog()->pluck('outcome')->all())->toBe(['accepted', 'wrong_code'])->and(($this->left)())->toBe(9)
        // The app still works, and its last time window was not forgotten.
        ->and($this->tryToSignIn()->token)->not->toBeNull()->and($this->tryToSignIn(code: $this->codes[1])->token)->not->toBeNull()
        ->and($this->tryToSignIn()->failure)->toBe(SignInOutcome::FAILED);
});

it('reads a code in any way people write it', function (Closure $write): void {
    DB::table('recovery_codes')->where('user_id', $this->anna->id)->limit(1)->update(['code_hash' => hash('sha256', '00111ABCDEFGHJKMNPQRSTVW')]);

    expect($this->tryToSignIn(code: $write('0011-1ABC-DEFG-HJKM-NPQR-STVW'))->token)->not->toBeNull();
})->with([
    'as shown' => [fn (string $code): string => $code],
    'small, with spaces' => [fn (string $code): string => ' '.strtolower(str_replace('-', ' ', $code))."\n"],
    'without dashes' => [fn (string $code): string => str_replace('-', '', $code)],
    'letters that look alike' => [fn (string $code): string => str_replace('0011-1', 'Oo1I-l', $code)],
    'other dashes and spaces' => [fn (string $code): string => str_replace('-', "\u{2013}\u{00A0}", $code)],
]);

it('never takes a code without the password, nor uses it up (example 25)', function (): void {
    expect($this->tryToSignIn('wrong', $this->codes[0])->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->tryToSignIn(code: $this->codes[0], email: 'bram@example.org')->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->securityLog()->pluck('outcome')->all())->toBe(['wrong_password', 'wrong_code'])->and(($this->left)())->toBe(10);
});

it('opens a password again that ten wrong codes closed', function (): void {
    $this->giveMethod($this->anna, ['code_failures' => 10]);
    expect($this->tryToSignIn('wrong', $this->codes[0])->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->tryToSignIn()->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->tryToSignIn(code: $this->codes[0])->token)->not->toBeNull()
        ->and($this->tryToSignIn()->token)->not->toBeNull();
});

it('gets nobody past a block, a wait or a missing method', function (array $values, string $reason): void {
    $this->giveMethod($this->anna, $values);

    expect($this->tryToSignIn(code: $this->codes[0])->failure)->toBe(SignInOutcome::FAILED)->and($this->securityLog()->last()->outcome)->toBe($reason)->and(($this->left)())->toBe(10);
})->with([
    'blocked' => [['blocked_at' => '2026-12-19 11:00:00'], 'blocked'],
    'waiting' => [['password_failures' => 5, 'password_wait_until' => '2026-12-19 12:01:00'], 'user_waits'],
    'no password' => [['password' => null], 'no_method'],
    'app never confirmed' => [['totp_confirmed_at' => null], 'no_method'],
]);

it('works when the app secret cannot be read any more, and leaves that as it is', function (): void {
    DB::table('users')->where('id', $this->anna->id)->update(['totp_secret' => 'damaged']);

    expect($this->tryToSignIn(code: $this->codes[0])->token)->not->toBeNull()->and($this->stored($this->anna)->totp_secret)->toBe('damaged');
});

it('confirms a sign-in too, once', function (): void {
    $this->signedIn($this->anna);
    $confirm = fn (): SignInOutcome => $this->askOutside($this->anna, ConfirmSignIn::class, ['password' => self::PASSWORD, 'code' => $this->codes[0]]);

    expect($confirm()->token)->not->toBeNull()->and($confirm()->failure)->toBe(SignInOutcome::FAILED)
        ->and(json_decode((string) $this->securityLog()->first()->changes, true))->toBe(['used_recovery_code' => ['old' => false, 'new' => true]]);
});

it('does the same work for a right and a wrong code when the password is wrong (ADR-0010)', function (): void {
    $work = function (string $code, string $email): array {
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->tryToSignIn('wrong', $code, $email);
        Event::forget(QueryExecuted::class);

        return $queries;
    };
    $this->tryToSignIn('wrong');
    $expected = $work('000000', 'anna@example.org');

    expect($work($this->codes[0], 'anna@example.org'))->toBe($expected)->and($work($this->codes[0], 'nobody@example.org'))->toBe($expected);
});

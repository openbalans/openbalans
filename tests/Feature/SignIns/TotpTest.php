<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\Totp;
use ParagonIE\ConstantTime\Base32;
use Tests\Support\Members\MakesMembers;
use Tests\Support\SignIns\MakesSignInMethods;

pest()->use(RefreshDatabase::class, MakesMembers::class, MakesSignInMethods::class);

it('follows the examples of RFC 6238', function (int $time, string $code): void {
    $this->travelTo("@{$time}");

    expect(app(Totp::class)->window(self::SECRET, $code, null))->toBe(intdiv($time, 30))->and($this->code())->toBe($code);
})->with([[59, '287082'], [1111111109, '081804'], [1234567890, '005924'], [20000000000, '353130']]);

it('accepts this window and the previous one, each once (example 24)', function (): void {
    $this->travelTo('2026-12-19 12:00:00 UTC');
    $now = intdiv(now()->getTimestamp(), 30);
    $window = fn (int $windows, ?int $last = null): ?int => app(Totp::class)->window(self::SECRET, $this->code($windows), $last);

    expect($window(0))->toBe($now)->and($window(-1))->toBe($now - 1)->and($window(-2))->toBeNull()->and($window(1))->toBeNull()
        ->and($window(0, $now))->toBeNull()->and($window(-1, $now - 1))->toBeNull()->and($window(0, $now - 1))->toBe($now)->and($window(-1, $now))->toBeNull();
});

it('refuses anything but the six digits', function (string $code): void {
    expect(app(Totp::class)->window(self::SECRET, $code, null))->toBeNull();
})->with(['', '0', '12345', 'abcdef', '1234567', "\0"]);

it('makes a new secret of 160 bits', function (): void {
    $secret = app(Totp::class)->newSecret();

    expect(strlen(Base32::decodeUpper($secret)))->toBe(20)->and(app(Totp::class)->newSecret())->not->toBe($secret);
});

it('stores the secret encrypted, also when the key is replaced (SEC-7)', function (): void {
    $anna = $this->person('Anna');
    $anna->forceFill(['totp_secret' => self::SECRET])->save();
    $stored = (string) DB::table('users')->value('totp_secret');
    $old = config('app.key');

    $useKeys = function (string $key, array $previous): void {
        config(['app.key' => $key, 'app.previous_keys' => $previous]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstances();
        User::encryptUsing(null);
    };
    $useKeys('base64:'.base64_encode(str_repeat('b', 32)), [$old]);

    expect($stored)->not->toContain(self::SECRET)->and(base64_decode($stored))->not->toContain(self::SECRET)
        ->and(User::query()->sole()->totp_secret)->toBe(self::SECRET)
        ->and(json_encode($anna))->not->toContain('totp')->not->toContain('password');
});

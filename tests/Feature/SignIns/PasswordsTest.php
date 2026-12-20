<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Openbalans\Platform\SignIns\PasswordPolicy;
use Openbalans\Platform\SignIns\Passwords;
use Tests\Support\SignIns\MakesSignInMethods;

pest()->use(MakesSignInMethods::class);

$problem = fn (string $password): ?string => app(PasswordPolicy::class)->problem($password, 'Anna van Dam', 'anna.van.dam1@example.org');

beforeEach(fn () => config(['app.name' => 'Books of Garage B', 'app.url' => 'https://books.garage-b.example.org:8443/x']));

it('only looks at the length, not at kinds of characters (example 20)', function (string $password, ?string $expected) use ($problem): void {
    expect($problem($password))->toBe($expected);
})->with([
    '14' => ['inventedhorses', 'too_short'], '15' => ['inventedhorsesx', null], '14 letters of two bytes' => [str_repeat('éà', 7), 'too_short'],
    '15 spaces and a letter' => [str_repeat(' ', 14).'x', null], '64 emoji' => [str_repeat('🧀', 64), null],
    '128' => [str_repeat('🧀ab ', 32), null], '129' => [str_repeat('🧀ab ', 32).'x', 'too_long'],
]);

it('refuses a word that everybody can guess here, also with digits around it (ASVS 6.2.11)', function (string $password, ?string $expected) use ($problem): void {
    expect($problem($password))->toBe($expected);
})->with([
    'product' => ['2026OpenBalans2026', 'forbidden_word'], 'name of this installation' => ['books of garage b1', 'forbidden_word'],
    'host name' => ['BOOKS.garage-b.example.org', 'forbidden_word'], 'own name' => ['Anna van Dam 1234', 'forbidden_word'], 'own name without spaces' => ['annavandam20261', 'forbidden_word'],
    'own address' => ['anna.van.dam1@example.org', 'forbidden_word'], 'word in a sentence' => ['openbalans is invented', null], 'only digits' => ['918273645546372', null],
]);

it('skips an empty word', function (): void {
    expect(app(PasswordPolicy::class)->problem('918273645546372', '12', 'anna@example.org'))->toBeNull();
});

it('refuses a leaked password without any network (example 22)', function () use ($problem): void {
    Http::fake();

    expect($problem('1qaz2wsx3edc4rfv'))->toBe('leaked')->and($problem('1qaz2wsx3edc4rfV!'))->toBeNull();
    Http::assertNothingSent();
});

it('ships enough leaked passwords, unreadable and with their source (ASVS 6.2.4)', function (): void {
    $lines = file(base_path('packages/platform/data/leaked-passwords.txt'), FILE_IGNORE_NEW_LINES);
    $hashes = preg_grep('/^[0-9a-f]{10}$/D', $lines);
    $comments = implode("\n", preg_grep('/^#/', $lines));

    expect(count($hashes))->toBeGreaterThan(3000)->and(count($hashes) + count(preg_grep('/^#/', $lines)))->toBe(count($lines))
        ->and($comments)->toContain('SecLists')->toMatch('/\b[0-9a-f]{40}\b/')->toContain('MIT')->toContain('Daniel Miessler');
});

it('hashes with Argon2id, at the cost that was chosen', function (): void {
    $hash = app(Passwords::class)->hash(self::PASSWORD);

    expect($hash)->toStartWith('$argon2id$v=19$m=19456,t=2,p=1$')
        ->and(app(Passwords::class)->check(self::PASSWORD, $hash))->toBeTrue()
        ->and(app(Passwords::class)->renewed(self::PASSWORD, $hash))->toBeNull();
});

it('compares all of a long password, and spaces too (examples 20 and 21)', function (string $password, string $other): void {
    $this->useCheapHashes();
    $hash = app(Passwords::class)->hash($password);

    expect(app(Passwords::class)->check($password, $hash))->toBeTrue()->and(app(Passwords::class)->check($other, $hash))->toBeFalse();
})->with([
    'last of 64 emoji' => [str_repeat('🧀', 64), str_repeat('🧀', 63).'🧁'],
    'space before' => [' invented horses ', 'invented horses '], 'space after' => [' invented horses ', ' invented horses'],
]);

it('checks nobody against a hash of the same cost, and nothing fits that', function (): void {
    $hashes = [];
    Hash::shouldReceive('check')->twice()->andReturnUsing(function (string $password, string $hash) use (&$hashes): bool {
        $hashes[] = $hash;

        return password_verify($password, $hash);
    });
    $isRight = app(Passwords::class)->check(self::PASSWORD, null);

    expect($isRight)->toBeFalse()->and($hashes[0])->toStartWith('$argon2id$v=19$m=19456,t=2,p=1$');

    // As long as a real one: otherwise the check would stop before the work.
    $real = password_hash('x', PASSWORD_ARGON2ID, ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1]);
    app(Passwords::class)->check(self::PASSWORD, null);
    expect(strlen($hashes[0]))->toBe(strlen($real));
});

it('never accepts for nobody, even if the hash would fit', function (): void {
    Hash::shouldReceive('check')->once()->andReturnTrue();

    expect(app(Passwords::class)->check(self::PASSWORD, null))->toBeFalse();
});

it('renews a hash of another cost', function (): void {
    $this->useCheapHashes();
    $old = app(Passwords::class)->hash(self::PASSWORD);
    config(['hashing.argon.time' => 2]);
    Hash::forgetDrivers();

    expect(app(Passwords::class)->renewed(self::PASSWORD, $old))->toStartWith('$argon2id$v=19$m=8,t=2,p=1$');
});

<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Models\User;

pest()->use(RefreshDatabase::class);

$create = (fn (string $email): User => User::query()->create(['name' => 'Anna', 'email' => $email]));

it('stores an address in lowercase, without spaces around it', function () use ($create): void {
    $create(' Anna@Example.ORG ');

    expect(DB::table('people')->value('email'))->toBe('anna@example.org');
});

it('looks up an address the way it is stored', function () use ($create): void {
    $create('anna@example.org');

    expect(User::query()->where('email', User::normalizeEmail(' ANNA@example.org '))->value('name'))->toBe('Anna');
});

it('has one account per address', function () use ($create): void {
    $create('anna@example.org');
    $create('ANNA@example.org');
})->throws(UniqueConstraintViolationException::class);

it('does not repeat an address that is taken, in any message (SEC-12)', function (Closure $take) use ($create): void {
    $create('anna@example.org');
    $thrown = null;

    try {
        $take($create);
    } catch (UniqueConstraintViolationException $thrown) {
    }

    for ($messages = ''; $thrown instanceof Throwable; $thrown = $thrown->getPrevious()) {
        $messages .= $thrown->getMessage().json_encode($thrown instanceof PDOException ? $thrown->errorInfo : null).json_encode($thrown instanceof QueryException ? $thrown->getBindings() : null);
    }

    expect($messages)->toContain('already has an account')->not->toContain('anna');
})->with([
    'new account' => [fn (Closure $create): User => $create('Anna@example.org')],
    'other address' => [fn (Closure $create): bool => $create('bram@example.org')->update(['email' => 'anna@example.org'])],
]);

it('really clears an app secret that was not loaded', function () use ($create): void {
    $user = $create('anna@example.org');
    $user->forceFill(['totp_secret' => 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'])->save();
    User::query()->select('id')->findOrFail($user->id)->forceFill(['totp_secret' => null])->save();

    expect(DB::table('people')->value('totp_secret'))->toBeNull();
});

it('has a handle for passkeys, whatever makes the row', function (): void {
    expect(fn () => DB::table('people')->insert(['name' => 'Anna', 'email' => 'anna@example.org']))->toThrow(QueryException::class);
});

// Around the model, because MySQL, MariaDB and SQL Server ignore case and accents by default.
it('compares case and accents of addresses on every database (DB-1)', function (string $other): void {
    $row = ['name' => 'Anna', 'email' => 'anna@example.org', 'webauthn_handle' => User::newWebauthnHandle()];
    DB::table('people')->insert($row);

    expect(DB::table('people')->where('email', $other)->exists())->toBeFalse()
        ->and(DB::table('people')->where('email', $row['email'])->exists())->toBeTrue()
        ->and(DB::table('people')->insert([...$row, 'email' => $other]))->toBeTrue();
})->with(['Anna@example.org', 'änna@example.org', 'anna@example.orɢ']);

it('refuses what is not a plain address, without repeating it (SEC-12)', function (string $email) use ($create): void {
    expect(fn (): User => $create($email))->toThrow(fn (InvalidArgumentException $exception) => expect($exception->getMessage())->not->toContain('example'))
        ->and(DB::table('people')->count())->toBe(0);
})->with([
    'no domain' => ['example'],
    'space inside' => ['an na@example.org'],
    'sign that becomes a k in lowercase' => ["an\u{212A}a@example.org"],
    'letters that look alike' => ['аnna@example.org'],
    'too long' => [str_repeat('a', 60).'@'.str_repeat('example.', 30).'org'],
]);

it('fits the longest address', function () use ($create): void {
    $email = str_repeat('a', 64).'@'.str_repeat(str_repeat('b', 62).'.', 2).str_repeat('c', 59).'.nl';

    expect($create($email)->fresh()?->email)->toBe($email);
});

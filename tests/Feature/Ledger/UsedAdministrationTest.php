<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Openbalans\Core\Ledger\LedgerTriggers;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

$administrations = fn (): array => DB::table('administrations')->orderBy('id')->get()->all();

$refuses = function (Closure $attempt, array $reasons = []) use ($administrations): void {
    $before = $administrations();
    LedgerRows::assertRefused($attempt, 'DATA-1:', $reasons);
    expect($administrations())->toEqual($before);
};

it('keeps the base currency of an administration with periods (DATA-1)', function (?string $currency) use ($refuses): void {
    LedgerRows::period();
    $update = LedgerRows::isMySql() ? 'update ignore' : 'update';

    // Without IGNORE, the column itself refuses NULL first on most databases.
    $refuses(
        fn () => DB::update("{$update} administrations set base_currency = ?", [$currency]),
        $currency === null ? ['sqlite' => 'DATA-1:|NOT NULL', 'pgsql' => 'DATA-1:|null value', 'sqlsrv' => 'NULL'] : [],
    );
})->with(['USD', 'eur', null]);

it('does not delete an administration with periods (DATA-1)', function () use ($refuses): void {
    LedgerRows::period();

    $refuses(fn () => DB::table('administrations')->delete(), ['sqlsrv' => 'REFERENCE constraint']);
});

it('never changes the id of an administration (DATA-1)', function () use ($refuses): void {
    LedgerRows::administration();

    $refuses(fn () => DB::table('administrations')->update(['id' => 999]), ['sqlsrv' => 'identity']);
});

it('also protects it when foreign keys are switched off (DATA-1)', function () use ($refuses): void {
    LedgerRows::draft(LedgerRows::period());

    Schema::withoutForeignKeyConstraints(function () use ($refuses): void {
        $refuses(fn () => DB::table('administrations')->delete());
        $refuses(fn () => DB::table('administrations')->update(['id' => 999]));

        // Entries without their period still belong to it.
        LedgerTriggers::without(fn (): int => DB::table('periods')->delete());
        $refuses(fn () => DB::table('administrations')->delete());
        $refuses(fn () => DB::table('administrations')->update(['base_currency' => 'USD']));
    });
})->skip(fn (): bool => ! in_array(LedgerRows::driver(), ['sqlite', 'mysql', 'mariadb'], true), 'Only the owner of a table can switch off its foreign keys here.');

it('refuses REPLACE with another base currency (DATA-1)', function () use ($refuses): void {
    LedgerRows::period();
    $administration = LedgerRows::administration();

    $refuses(fn () => DB::statement("replace into administrations (id, name, base_currency) values ({$administration}, 'Other', 'USD')"));
})->skip(fn (): bool => ! in_array(LedgerRows::driver(), ['sqlite', 'mysql', 'mariadb'], true), 'PostgreSQL and SQL Server have no REPLACE.');

it('leaves the name free, and everything of an administration without periods (DATA-1)', function (): void {
    LedgerRows::period();
    $used = DB::table('administrations')->where('id', LedgerRows::administration());
    $empty = DB::table('administrations')->where('id', LedgerRows::administration(2));

    expect($used->update(['name' => 'Other', 'base_currency' => 'EUR']))->toBe(1)
        ->and($empty->update(['base_currency' => 'USD']))->toBe(1)
        ->and($empty->delete())->toBe(1);
});

it('changes the administrations table without losing a trigger or a row (DB-2)', function () use ($refuses): void {
    LedgerRows::period();

    LedgerTriggers::without(function (): void {
        Schema::table('administrations', fn (Blueprint $table) => $table->string('name', 300)->change());
    });

    expect(LedgerTriggers::missing())->toBe([])->and(DB::table('periods')->count())->toBe(1);
    $refuses(fn () => DB::table('administrations')->update(['base_currency' => 'USD']));
});

<?php

declare(strict_types=1);

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

$used = fn (string $table): Builder => DB::table($table)->where($table === 'account_rgs_mappings' ? 'account_id' : 'id', match ($table) {
    'journals' => LedgerRows::journal(), 'fiscal_years' => LedgerRows::fiscalYear(), default => LedgerRows::account(),
});
$other = '00000000-0000-7000-8000-000000000000';

$changes = [
    'code of an account' => ['accounts', ['code' => '4501']],
    'type of an account' => ['accounts', ['type' => 'asset']],
    'uuid of an account' => ['accounts', ['uuid' => $other]],
    'version of an RGS code' => ['account_rgs_mappings', ['rgs_version' => '4.0']],
    'RGS code emptied' => ['account_rgs_mappings', ['rgs_code' => '']],
    'code of a journal' => ['journals', ['code' => 'GEN']],
    'type of a journal' => ['journals', ['type' => 'sales']],
    'uuid of a journal' => ['journals', ['uuid' => $other]],
    'currency of a journal' => ['journals', ['fixed_currency' => 'USD']],
    'account of a journal' => ['journals', ['offset_account_id' => fn (): int => LedgerRows::account()]],
    'start of a year' => ['fiscal_years', ['starts_on' => '2026-01-02']],
    'end of a year' => ['fiscal_years', ['ends_on' => '2026-12-30']],
    'prefix of a year' => ['fiscal_years', ['number_prefix' => '2025']],
    'uuid of a year' => ['fiscal_years', ['uuid' => $other]],
];

it('keeps what a final entry refers to (LED-2, LED-7)', function (string $table, array $values) use ($used): void {
    LedgerRows::final(LedgerRows::period());
    $values = array_map(value(...), $values);

    LedgerRows::assertRefused(fn (): int => $used($table)->update($values), 'LED-2:');
})->with($changes);

it('leaves the same free while there are only drafts, except in a year (LED-2)', function (string $table, array $values) use ($used): void {
    LedgerRows::draft(LedgerRows::period());
    $values = array_map(value(...), $values);

    $table === 'fiscal_years'
        ? LedgerRows::assertRefused(fn (): int => $used($table)->update($values), 'LED-2:')
        : expect($used($table)->update($values))->toBe(1);
})->with($changes);

it('replaces the RGS code of a used account, but never removes it (LED-2)', function () use ($used): void {
    LedgerRows::final(LedgerRows::period());

    LedgerRows::assertRefused(fn (): int => $used('account_rgs_mappings')->delete(), 'LED-2:');
    expect($used('account_rgs_mappings')->update(['rgs_code' => 'WBedAlkOal']))->toBe(1);
});

it('refuses to empty the table with RGS codes where a trigger can stop it (LED-2)', function (): void {
    LedgerRows::final(LedgerRows::period());

    LedgerRows::assertRefused(fn () => DB::table('account_rgs_mappings')->truncate(), 'LED-2:');
})->skip(fn (): bool => ! in_array(LedgerRows::driver(), ['pgsql', 'sqlite'], true), 'MySQL, MariaDB and SQL Server have no trigger for it, see ADR-0002.');

it('does not delete accounts, journals or years with entries (LED-2)', function (string $table) use ($used): void {
    LedgerRows::final(LedgerRows::period());

    LedgerRows::assertRefused(fn (): int => $used($table)->delete(), '(?i)foreign key constraint|REFERENCE constraint');
})->with(['accounts', 'journals', 'fiscal_years']);

it('leaves the name and the blocking of used books free', function () use ($used): void {
    LedgerRows::final(LedgerRows::period());
    $blocked = ['name' => 'Anders', 'blocked_at' => '2026-02-01 12:00:00'];

    expect($used('accounts')->update([...$blocked, 'normal_side' => 'credit']))->toBe(1)
        ->and($used('journals')->update($blocked))->toBe(1);
});

it('refuses REPLACE on what a final entry refers to (LED-2)', function (string $table, array $values) use ($used): void {
    LedgerRows::final(LedgerRows::period());
    $row = [...(array) $used($table)->sole(), ...array_map(value(...), $values)];
    $names = implode(', ', array_keys($row));
    $marks = implode(', ', array_fill(0, count($row), '?'));

    LedgerRows::assertRefused(fn () => DB::insert("replace into {$table} ({$names}) values ({$marks})", array_values($row)), '(?i)LED-2:|foreign key constraint');
})->with($changes)->skip(fn (): bool => ! in_array(LedgerRows::driver(), ['sqlite', 'mysql', 'mariadb'], true), 'PostgreSQL and SQL Server have no REPLACE.');

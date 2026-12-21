<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

// Direct SQL only. The core refuses the same first, see EntryRulesTest.
$dollars = [10000, 'USD', 9346];
$period = fn (): int => LedgerRows::period();

it('refuses a line that is wrong in itself (LED-3, LED-4)', function (array $line, array $values, string $reason) use ($period): void {
    $entry = LedgerRows::draft($period());

    LedgerRows::assertRefused(fn (): bool => DB::table('journal_lines')->insert(LedgerRows::line($entry, $line, $values)), $reason);
    // The same for a line that was right before.
    $id = DB::table('journal_lines')->insertGetId(LedgerRows::line($entry, [10000, 'USD', 9346]));
    $row = array_diff_key(LedgerRows::line($entry, $line, $values), array_diff_key(['line_no' => 0], $values));
    LedgerRows::assertRefused(fn (): int => DB::table('journal_lines')->where('id', $id)->update($row), $reason);
})->with([
    'euro with another base amount' => [[100, 'EUR', 99], [], 'LED-3:'],
    'exchange difference in euro' => [[0, 'EUR', 99], [], 'LED-3:'],
    'euro with a rate' => [[100, 'EUR', 100], ['rate' => '1'], 'LED-4:'],
    'euro with the source of a rate' => [[100, 'EUR', 100], ['rate_source' => 'ecb'], 'LED-4:'],
    'euro with three decimals' => [[100, 'EUR', 100], ['currency_exponent' => 3], 'LED-3:'],
    'five decimals' => [$dollars, ['currency_exponent' => 5], 'LED-3:'],
    'negative decimals' => [$dollars, ['currency_exponent' => -1], 'LED-3:'],
    'only a base amount on an ordinary line' => [[0, 'USD', 100], ['line_kind' => 'ordinary'], 'LED-1:'],
    'an amount on an exchange difference' => [$dollars, ['line_kind' => 'exchange_difference'], 'LED-1:'],
    'an amount on a revaluation' => [$dollars, ['line_kind' => 'revaluation'], 'LED-1:'],
    'unknown kind' => [$dollars, ['line_kind' => 'other'], 'LED-1:'],
    'kind in capitals' => [$dollars, ['line_kind' => 'Ordinary'], 'LED-1:'],
    'no rate' => [$dollars, ['rate' => null], 'LED-4:'],
    'no basis' => [$dollars, ['rate_basis' => null], 'LED-4:'],
    'unknown basis' => [$dollars, ['rate_basis' => 'inverse'], 'LED-4:'],
    'no date of the rate' => [$dollars, ['rate_date' => null], 'LED-4:'],
    'no source of the rate' => [$dollars, ['rate_source' => null], 'LED-4:'],
    'empty source of the rate' => [$dollars, ['rate_source' => ''], 'LED-4:'],
    'half a rate on an exchange difference' => [[0, 'USD', 100], ['rate' => '1.07'], 'LED-4:'],
    'rate of zero' => [$dollars, ['rate' => '0'], 'LED-4:'],
    'negative rate' => [$dollars, ['rate' => '-1.07'], 'LED-4:'],
    'line number zero' => [$dollars, ['line_no' => 0], 'LED-2:'],
]);

it('takes every number of decimals, also four (LED-3)', function (int $digits) use ($period): void {
    $values = ['currency_exponent' => $digits];
    $entry = LedgerRows::draft($period(), []);
    DB::table('journal_lines')->insert([LedgerRows::line($entry, [10000, 'CLF', 1], $values), LedgerRows::line($entry, [-10000, 'CLF', -1], $values)]);

    expect(LedgerRows::finalize($entry))->toBe(1);
})->with([0, 3, 4]);

it('adds up the largest amounts exactly (LED-1)', function (int $last, bool $isBalanced) use ($period): void {
    $lines = array_map(fn (int $amount): array => [$amount, 'EUR', $amount], [PHP_INT_MAX, PHP_INT_MAX, -PHP_INT_MAX, $last]);
    $entry = LedgerRows::draft($period(), $lines);

    $isBalanced
        ? expect(LedgerRows::finalize($entry))->toBe(1)
        : LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry), 'LED-1:');
})->with([[-PHP_INT_MAX, true], [1 - PHP_INT_MAX, false], [PHP_INT_MAX, false]]);

it('has every line number of an entry once', function () use ($period): void {
    $entry = LedgerRows::draft($period(), []);
    $line = fn (): array => LedgerRows::line($entry, values: ['line_no' => 1]);
    DB::table('journal_lines')->insert($line());

    LedgerRows::assertRefused(fn (): bool => DB::table('journal_lines')->insert($line()), '(?i)unique|duplicate');
});

it('refuses a final entry that does not fit the books (LED-1, LED-2, LED-8)', function (Closure $break, string $reason) use ($period): void {
    $entry = LedgerRows::draft($period());
    $break($entry);

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry), $reason);
})->with([
    'blocked account' => [fn (): int => DB::table('accounts')->update(['blocked_at' => '2026-01-01 12:00:00']), 'LED-2: an account'],
    'no RGS code' => [fn (): int => DB::table('account_rgs_mappings')->delete(), 'LED-2: an account'],
    'blocked journal' => [fn (): int => DB::table('journals')->update(['blocked_at' => '2026-01-01 12:00:00']), 'LED-2: the journal'],
    'something left on 1190' => [fn (int $entry): bool => DB::table('journal_lines')->insert([
        LedgerRows::line($entry, [100, 'EUR', 100], ['account_id' => LedgerRows::account(code: '1190')]), LedgerRows::line($entry, [-100, 'EUR', -100]),
    ]), 'LED-1: account 1190'],
    'bank account in another currency' => [fn (): int => LedgerRows::journal(code: 'USD', values: ['type' => 'bank', 'offset_account_id' => LedgerRows::account(), 'fixed_currency' => 'USD']), 'LED-3: a line'],
]);

it('takes 1190 when it ends at zero in euro (LED-1)', function () use ($period): void {
    $entry = LedgerRows::draft($period(), []);
    $clearing = ['account_id' => LedgerRows::account(code: '1190')];
    DB::table('journal_lines')->insert([
        LedgerRows::line($entry, [-9346, 'EUR', -9346]), LedgerRows::line($entry, [9346, 'EUR', 9346], $clearing),
    ]);
    DB::table('journal_lines')->insert([LedgerRows::line($entry, [10000, 'USD', 9346]), LedgerRows::line($entry, [-10000, 'USD', -9346], $clearing)]);

    expect(LedgerRows::finalize($entry))->toBe(1);
});

it('numbers without a gap or a double, per journal and year (LED-7)', function (int $number, string $reason) use ($period): void {
    $period = $period();
    LedgerRows::final($period);
    LedgerRows::final($period);
    $entry = LedgerRows::draft($period);

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, ['number' => $number]), $reason);
})->with([
    'gap' => [4, 'LED-7:'], 'zero' => [0, 'LED-[27]:'], 'negative' => [-1, 'LED-[27]:'], 'taken' => [2, '(?i)unique|duplicate'], 'the first again' => [1, '(?i)unique|duplicate'],
]);

it('starts every journal and year at 1 (LED-7)', function () use ($period): void {
    LedgerRows::final($period());
    $next = LedgerRows::period(['fiscal_year_id' => LedgerRows::otherFiscalYear(), 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31']);

    foreach ([['journal_id' => LedgerRows::journal(code: 'VRK')], ['period_id' => $next, 'entry_date' => '2027-01-15']] as $values) {
        $entry = LedgerRows::draft((int) ($values['period_id'] ?? DB::table('periods')->min('id')), values: $values);
        LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, ['number' => 2]), 'LED-7:');
        expect(LedgerRows::finalize($entry, ['number' => 1]))->toBe(1);
    }
});

it('fixes every column of a final entry and its lines (LED-2)', function (string $table) use ($period): void {
    $id = LedgerRows::final($period());
    $row = (array) DB::table($table)->where($table === 'journal_entries' ? 'id' : 'journal_entry_id', $id)->first();

    foreach (array_diff(array_keys($row), ['id']) as $column) {
        LedgerRows::assertRefused(fn (): int => DB::table($table)->where('id', $row['id'])->update([$column => $row[$column]]), 'LED-2:');
    }
})->with(['journal_entries', 'journal_lines']);

it('takes a source once, as exactly the same text on every database (LED-9, DB-1)', function () use ($period): void {
    $period = $period();
    $source = ['source_type' => 'bank', 'source_id' => 'abc', 'source_version' => 'v', 'source_part' => 'p'];
    LedgerRows::draft($period, [], $source);

    LedgerRows::assertRefused(fn (): int => LedgerRows::draft($period, [], $source), '(?i)unique|duplicate');
    foreach ($source as $column => $value) {
        expect(LedgerRows::draft($period, [], [...$source, $column => strtoupper($value)]))->toBeGreaterThan(0);
    }
});

it('reverses an entry at most once (LED-2)', function () use ($period): void {
    $period = $period();
    $original = LedgerRows::final($period);
    LedgerRows::draft($period, [], ['reverses_entry_id' => $original]);

    LedgerRows::assertRefused(fn (): int => LedgerRows::draft($period, [], ['reverses_entry_id' => $original]), '(?i)unique|duplicate');
});

it('refuses a document date and a date of a rate that do not exist (LED-4, LED-8)', function () use ($period): void {
    $entry = LedgerRows::draft($period());
    $date = LedgerRows::driver() === 'pgsql' ? 'infinity' : '2026-02-30';
    if (LedgerRows::isMySql()) {
        DB::unprepared("set sql_mode = 'ALLOW_INVALID_DATES'");
    }

    LedgerRows::assertRefused(fn (): int => DB::table('journal_entries')->update(['document_date' => $date]), 'LED-8:');
    LedgerRows::assertRefused(fn (): bool => DB::table('journal_lines')->insert(LedgerRows::line($entry, [10000, 'USD', 9346], ['rate_date' => $date])), 'LED-4:');
})->skip(fn (): bool => LedgerRows::driver() === 'sqlsrv', 'SQL Server only stores dates that exist.');

it('keeps a rate as text on SQLite, in plain digits (LED-4)', function (string $rate) use ($period): void {
    $entry = LedgerRows::draft($period());

    LedgerRows::assertRefused(fn (): bool => DB::table('journal_lines')->insert(LedgerRows::line($entry, [10000, 'USD', 9346], ['rate' => $rate])), 'LED-4:');
})->with(['1,07', '1e3', 'x', '1.0.7', '.', '1.', '.5', '1.0700000000001', '1000000000000', '0.000'])->skip(fn (): bool => LedgerRows::driver() !== 'sqlite', 'The other databases have a decimal column.');

it('keeps whole numbers on SQLite (LED-3, LED-7)', function () use ($period): void {
    $entry = LedgerRows::draft($period());

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, ['number' => 1.5]), 'LED-[27]:');
    LedgerRows::assertRefused(fn (): int => DB::table('journal_lines')->update(['currency_exponent' => 2.5]), 'LED-3:');
})->skip(fn (): bool => LedgerRows::driver() !== 'sqlite', 'The other databases have whole number columns.');

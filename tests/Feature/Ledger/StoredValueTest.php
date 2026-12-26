<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Ledger\Models\Journal;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Ledger\Models\JournalLine;
use Openbalans\Core\Ledger\Models\JournalSequence;
use Openbalans\Core\Ledger\Models\Period;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

// What the databases without this problem say themselves.
$notNull = '(?i)not null|be null|null value|value null|identity|datatype mismatch|LED-|DATA-1';

$columns = [
    ['periods', 'id'], ['periods', 'administration_id'], ['periods', 'fiscal_year_id'], ['periods', 'number'], ['periods', 'starts_on'], ['periods', 'ends_on'],
    ['journal_entries', 'id'], ['journal_entries', 'administration_id'], ['journal_entries', 'period_id'],
    ['journal_entries', 'entry_date'], ['journal_entries', 'status'],
    ['journal_entries', 'uuid'], ['journal_entries', 'journal_id'], ['journal_entries', 'fiscal_year_id'], ['journal_entries', 'kind'], ['journal_entries', 'description'],
    ['journal_entries', 'source_type'], ['journal_entries', 'source_id'], ['journal_entries', 'source_version'], ['journal_entries', 'source_part'], ['journal_entries', 'source_hash'],
    ['journal_entries', 'created_by'], ['journal_entries', 'channel'],
    ['journal_lines', 'id'], ['journal_lines', 'administration_id'], ['journal_lines', 'journal_entry_id'],
    ['journal_lines', 'amount'], ['journal_lines', 'currency'], ['journal_lines', 'base_amount'],
    ['journal_lines', 'line_no'], ['journal_lines', 'line_kind'], ['journal_lines', 'account_id'], ['journal_lines', 'currency_exponent'],
];

// MySQL and MariaDB turn NULL into 0, '' or 0000-00-00 after the trigger has run, with IGNORE or without strict mode.
$modes = ['plain', 'ignore', 'not strict'];

$verb = function (string $verb, string $mode): string {
    if ($mode !== 'plain' && ! LedgerRows::isMySql()) {
        test()->markTestSkipped('Only MySQL and MariaDB replace NULL by another value.');
    }

    if ($mode === 'not strict') {
        DB::unprepared("set sql_mode = ''");
    }

    return $mode === 'ignore' ? "{$verb} ignore" : $verb;
};

$byTrigger = ['mysql' => 'LED-|DATA-1', 'mariadb' => 'LED-|DATA-1'];

it('refuses to empty a column (LED-2, LED-3, LED-8)', function (string $mode) use ($columns, $verb, $notNull, $byTrigger): void {
    LedgerRows::draft(LedgerRows::period());
    LedgerRows::february();
    $update = $verb('update', $mode);

    foreach ($columns as [$table, $column]) {
        foreach (DB::table($table)->pluck('id') as $id) {
            LedgerRows::assertRefused(
                fn () => DB::update("{$update} {$table} set {$column} = null where id = {$id}"),
                $notNull,
                $mode === 'plain' ? [] : $byTrigger,
            );
        }
    }
})->with($modes);

it('refuses a new row with an empty column (LED-2, LED-3, LED-8)', function (string $mode) use ($columns, $verb, $notNull, $byTrigger): void {
    $entry = LedgerRows::draft(LedgerRows::period());
    $administration = LedgerRows::administration();
    $rows = [
        'periods' => ['administration_id' => $administration, 'fiscal_year_id' => LedgerRows::fiscalYear(), 'number' => 2, 'starts_on' => '2026-02-01', 'ends_on' => '2026-02-28'],
        'journal_entries' => LedgerRows::entry($administration),
        'journal_lines' => LedgerRows::line($entry),
    ];
    $insert = $verb('insert', $mode);

    foreach (array_filter($columns, fn (array $column): bool => $column[1] !== 'id') as [$table, $column]) {
        $row = [...$rows[$table], $column => null];
        $names = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));

        LedgerRows::assertRefused(
            fn () => DB::insert("{$insert} into {$table} ({$names}) values ({$marks})", array_values($row)),
            $notNull,
            $mode === 'plain' ? [] : $byTrigger,
        );
    }
})->with($modes);

it('does not finalize with an empty date or period (LED-8)', function (string $mode) use ($verb, $notNull, $byTrigger): void {
    $entry = LedgerRows::draft(LedgerRows::period());
    $update = $verb('update', $mode);

    foreach (['entry_date', 'period_id'] as $column) {
        LedgerRows::assertRefused(
            fn () => DB::update("{$update} journal_entries set status = 'final', posted_at = '2026-02-01 12:00:00', number = 1, approved_by = 'user:2', {$column} = null where id = {$entry}"),
            $notNull,
            $byTrigger,
        );
    }
})->with($modes);

it('does not store an invalid date as zero (LED-2, LED-8)', function (string $mode) use ($verb): void {
    $entry = LedgerRows::draft(LedgerRows::period());
    $empty = LedgerRows::february();
    $update = $verb('update', $mode);

    LedgerRows::assertRefused(fn () => DB::update("{$update} periods set starts_on = 'unknown' where id = {$empty}"), 'LED-8:');
    LedgerRows::assertRefused(fn () => DB::update("{$update} journal_entries set entry_date = 'unknown' where id = {$entry}"), 'LED-8:');
    LedgerRows::assertRefused(fn () => DB::update("{$update} journal_entries set status = 'final', number = 1, approved_by = 'user:2', posted_at = 'unknown' where id = {$entry}"), 'LED-2:');
})->with(['ignore', 'not strict']);

it('refuses a date that does not exist (LED-2, LED-8)', function (): void {
    $period = LedgerRows::period();
    $entry = LedgerRows::draft($period);
    $february = DB::table('periods')->where('id', LedgerRows::february());
    $may = ['starts_on' => '2026-05-01', 'ends_on' => '2026-05-31'];
    $dates = match (LedgerRows::driver()) {
        'pgsql' => ['infinity' => 'infinity', '-infinity' => '-infinity'],
        'sqlite' => ['2026-02-30' => '2026-02-30 12:00:00', 'yesterday' => 'yesterday', '2026-02-00' => '2026-02-01'],
        default => ['2026-02-30' => '2026-02-30 12:00:00', '2026-02-00' => '2026-02-00 12:00:00', '2026-00-10' => '2026-00-10 12:00:00'],
    };
    if (LedgerRows::isMySql()) {
        DB::unprepared("set sql_mode = 'ALLOW_INVALID_DATES'");
    }

    foreach ($dates as $date => $time) {
        LedgerRows::assertRefused(fn (): int => LedgerRows::period([...$may, 'starts_on' => $date]), 'LED-8:');
        LedgerRows::assertRefused(fn (): int => LedgerRows::period([...$may, 'ends_on' => $date]), 'LED-8:');
        LedgerRows::assertRefused(fn (): int => LedgerRows::period([...$may, 'closed_at' => $time]), 'LED-8:');
        LedgerRows::assertRefused(fn () => $february->update(['ends_on' => $date]), 'LED-8:');
        LedgerRows::assertRefused(fn () => $february->update(['closed_at' => $time]), 'LED-8:');
        LedgerRows::assertRefused(fn (): int => LedgerRows::draft($period, [], ['entry_date' => $date]), 'LED-8:');
        LedgerRows::assertRefused(fn () => DB::table('journal_entries')->update(['entry_date' => $date]), 'LED-8:');
        LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, ['posted_at' => $time]), 'LED-2:');
    }
})->skip(fn (): bool => LedgerRows::driver() === 'sqlsrv', 'SQL Server only stores dates that exist.');

// The trigger sees the value after the conversion, so it cannot tell that a fraction was lost. The core has to refuse it.
it('never stores a fraction of a minor unit, but may round it (LED-3)', function (): void {
    $entry = LedgerRows::draft(LedgerRows::period(), []);
    // In dollars, because both amounts of a line in euro are the same.
    $row = LedgerRows::line($entry, [10, 'USD', 10], ['line_no' => 1]);
    $names = implode(', ', array_keys($row));
    $sql = fn (string $amount): string => "insert into journal_lines ({$names}) values (".implode(', ', array_map(fn (string $name): string => $name === 'amount' ? $amount : '?', array_keys($row))).')';
    $values = array_values(array_diff_key($row, ['amount' => 0]));
    $result = function (string $sql, array $bindings): int|string {
        try {
            DB::insert($sql, $bindings);
        } catch (QueryException) {
            return 'refused';
        }

        $amount = (int) DB::table('journal_lines')->value('amount');
        DB::table('journal_lines')->delete();

        return $amount;
    };

    expect([
        'in the query' => $result($sql('10.5'), $values),
        'as a parameter' => $result($sql('?'), array_values([...$row, 'amount' => 10.5])),
    ])->toBe(match (LedgerRows::driver()) {
        'sqlite' => ['in the query' => 'refused', 'as a parameter' => 'refused'],
        'pgsql' => ['in the query' => 11, 'as a parameter' => 'refused'],
        'sqlsrv' => ['in the query' => 10, 'as a parameter' => 'refused'],
        default => ['in the query' => 11, 'as a parameter' => 11],
    });
});

it('keeps types that SQLite does not enforce itself (LED-3, LED-8)', function (): void {
    $period = LedgerRows::period();
    $entry = LedgerRows::draft($period);

    foreach (['amount' => 10.5, 'base_amount' => 'abc'] as $column => $value) {
        LedgerRows::assertRefused(fn () => DB::table('journal_lines')->insert(LedgerRows::line($entry, values: [$column => $value])), 'LED-3:');
        LedgerRows::assertRefused(fn () => DB::table('journal_lines')->update([$column => $value]), 'LED-3:');
    }
    // A currency as bytes looks the same, but does not compare as equal to the text.
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->update(['currency' => DB::raw("x'455552'")]), 'LED-3:');
    // Text functions stop at a zero byte, so they do not see what follows.
    $tail = DB::raw("'EUR' || char(0) || 'x'");
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->update(['currency' => $tail]), 'LED-3:');
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->insert(LedgerRows::line($entry, values: ['currency' => $tail])), 'LED-3:');

    foreach (['2026-1-5', '2026-02-30', '2026-01-05 00:00:00', 'now'] as $date) {
        LedgerRows::assertRefused(fn () => DB::table('journal_entries')->update(['entry_date' => $date]), 'LED-8:');
        LedgerRows::assertRefused(fn (): int => LedgerRows::draft($period, [], ['entry_date' => $date]), 'LED-8:');
        LedgerRows::assertRefused(fn (): int => LedgerRows::february(['ends_on' => $date]), 'LED-8:');
    }
})->skip(fn (): bool => LedgerRows::driver() !== 'sqlite', 'The column types of the other databases refuse or convert these values.');

it('reads ids and numbers as integers, also from a database that gives them as text (LED-3)', function (string $model, array $columns): void {
    $row = new $model()->setRawAttributes(array_map(fn (int $value): string => (string) $value, $columns));

    expect(array_map(fn (string $column): mixed => $row->getAttribute($column), array_keys($columns)))->toBe(array_values($columns));
})->with([
    'line' => [JournalLine::class, ['line_no' => 2, 'account_id' => 7, 'amount' => -1250, 'currency_exponent' => 3, 'base_amount' => -1168]],
    'entry' => [JournalEntry::class, ['journal_id' => 3, 'fiscal_year_id' => 4, 'period_id' => 5, 'number' => 12]],
    'period' => [Period::class, ['fiscal_year_id' => 4, 'number' => 11]],
    'journal' => [Journal::class, ['offset_account_id' => 7]],
    'series' => [JournalSequence::class, ['last_number' => 41]],
]);

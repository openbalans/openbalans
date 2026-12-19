<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

// SQL Server only takes explicit ids, and so an upsert by id, after this setting.
$upsert = function (string $table, array $row): void {
    if (LedgerRows::driver() === 'sqlsrv') {
        DB::unprepared("set identity_insert {$table} on");
    }

    try {
        DB::table($table)->upsert([$row], ['id'], array_values(array_diff(array_keys($row), ['id'])));
    } finally {
        if (LedgerRows::driver() === 'sqlsrv') {
            DB::unprepared("set identity_insert {$table} off");
        }
    }
};

$entryRow = fn (int $id, int $period): array => [
    'id' => $id, 'administration_id' => LedgerRows::administration(), 'period_id' => $period, 'entry_date' => '2026-01-16', 'description' => 'Other', 'status' => 'draft',
];

it('refuses an upsert on final rows and used periods', function () use ($upsert, $entryRow): void {
    $period = LedgerRows::period(['number' => 1]);
    $entry = LedgerRows::final($period);
    $draft = LedgerRows::draft($period);
    $line = ['id' => LedgerRows::firstLine($entry), ...LedgerRows::line($draft)];

    LedgerRows::assertRefused(fn () => $upsert('journal_entries', $entryRow($entry, $period)), 'LED-2:');
    LedgerRows::assertRefused(fn () => $upsert('journal_lines', $line), 'LED-2:');
    LedgerRows::assertRefused(fn () => $upsert('periods', ['id' => $period, 'administration_id' => LedgerRows::administration(), 'fiscal_year_id' => LedgerRows::fiscalYear(), 'number' => 1, 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-30']), 'LED-8:');
});

it('refuses REPLACE, which deletes the old row first', function () use ($entryRow): void {
    $replace = fn (string $table, array $row) => DB::statement(
        "replace into {$table} (".implode(', ', array_keys($row)).') values ('.implode(', ', array_fill(0, count($row), '?')).')',
        array_values($row),
    );
    $period = LedgerRows::period(['number' => 1]);
    $entry = LedgerRows::final($period);
    $draft = LedgerRows::draft($period);

    LedgerRows::assertRefused(fn () => $replace('journal_entries', $entryRow($entry, $period)), 'LED-2:');
    LedgerRows::assertRefused(fn () => $replace('journal_lines', ['id' => LedgerRows::firstLine($entry), ...LedgerRows::line($draft)]), 'LED-2:');
    LedgerRows::assertRefused(fn () => $replace('periods', ['id' => $period, 'administration_id' => LedgerRows::administration(), 'fiscal_year_id' => LedgerRows::fiscalYear(), 'number' => 1, 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-30']), 'LED-8:');
})->skip(fn (): bool => ! in_array(LedgerRows::driver(), ['sqlite', 'mysql', 'mariadb'], true), 'PostgreSQL and SQL Server have no REPLACE.');

it('never changes a primary key', function (): void {
    $period = LedgerRows::period();
    $entry = LedgerRows::draft($period, []);
    LedgerRows::draft($period);
    $empty = LedgerRows::february();

    // On SQL Server the column is an identity, which cannot be updated at all.
    [$entryReason, $periodReason] = LedgerRows::driver() === 'sqlsrv' ? ['identity', 'identity'] : ['LED-2:', 'LED-8:'];

    LedgerRows::assertRefused(fn () => DB::table('journal_entries')->where('id', $entry)->update(['id' => 999]), $entryReason);
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->where('id', DB::table('journal_lines')->max('id'))->update(['id' => 999]), $entryReason);
    LedgerRows::assertRefused(fn () => DB::table('periods')->where('id', $empty)->update(['id' => 999]), $periodReason);
});

it('refuses statements that ask to ignore errors', function (): void {
    $ignore = match (LedgerRows::driver()) {
        'sqlite' => 'or ignore',
        'mysql', 'mariadb' => 'ignore',
        default => '', // PostgreSQL and SQL Server have no such form; the plain statement must be refused too.
    };
    $entry = LedgerRows::final(LedgerRows::period());
    $administration = LedgerRows::administration();

    LedgerRows::assertRefused(fn () => DB::update("update {$ignore} journal_entries set description = 'Other'"), 'LED-2:');
    LedgerRows::assertRefused(fn () => DB::update("update {$ignore} journal_lines set amount = 0"), 'LED-2:');
    LedgerRows::assertRefused(fn () => DB::insert(
        "insert {$ignore} into journal_lines (administration_id, journal_entry_id, amount, currency, base_amount) values ({$administration}, {$entry}, 1, 'EUR', 1)",
    ), 'LED-2:');
});

it('refuses TRUNCATE where a trigger or key can stop it', function (): void {
    LedgerRows::final(LedgerRows::period());

    // MySQL, MariaDB and SQL Server have no trigger for it, so there it stays possible on journal_lines (see ADR-0002).
    // On SQLite the query builder runs a DELETE.
    [$tables, $reason] = in_array(LedgerRows::driver(), ['pgsql', 'sqlite'], true)
        ? [['journal_lines', 'journal_entries', 'periods'], 'LED-[28]:']
        : [['journal_entries', 'periods'], '(?i)foreign key constraint'];

    foreach ($tables as $table) {
        LedgerRows::assertRefused(fn () => DB::table($table)->truncate(), $reason);
    }
});

it('refuses other rows in the same statement as finalizing', function (): void {
    $entry = LedgerRows::draft(LedgerRows::period());
    $administration = LedgerRows::administration();
    $statements = LedgerRows::driver() === 'pgsql'
        ? ["with line as (insert into journal_lines (administration_id, journal_entry_id, amount, currency, base_amount) values ({$administration}, {$entry}, 1, 'EUR', 1))
            update journal_entries set status = 'final', finalized_at = now() where id = {$entry}",
            "with entry as (update journal_entries set status = 'final', finalized_at = now() where id = {$entry})
            insert into journal_lines (administration_id, journal_entry_id, amount, currency, base_amount) values ({$administration}, {$entry}, 1, 'EUR', 1)"]
        // Straight, so that both orders are really tried instead of what the optimizer prefers.
        : array_map(
            fn (string $tables): string => "update {$tables} on l.journal_entry_id = e.id set e.status = 'final', e.finalized_at = now(), l.amount = l.amount + 5",
            ['journal_entries e straight_join journal_lines l', 'journal_lines l straight_join journal_entries e'],
        );

    foreach ($statements as $statement) {
        LedgerRows::assertRefused(fn () => DB::statement($statement), 'LED-[12]:');
    }
    expect(LedgerRows::status($entry))->toBe('draft');
})->skip(fn (): bool => in_array(LedgerRows::driver(), ['sqlite', 'sqlsrv'], true), 'SQLite and SQL Server change one table per statement.');

it('copies lines from a query that also reads the entries', function (): void {
    $period = LedgerRows::period();
    $from = LedgerRows::final($period);
    $to = LedgerRows::draft($period, []);

    DB::insert("insert into journal_lines (administration_id, journal_entry_id, amount, currency, base_amount)
        select l.administration_id, {$to}, -l.amount, l.currency, -l.base_amount
        from journal_lines l join journal_entries e on e.id = l.journal_entry_id where e.id = {$from}");

    expect(LedgerRows::finalize($to))->toBe(1);
});

it('keeps a final entry within its administration when foreign keys are switched off', function (): void {
    $entry = LedgerRows::draft(LedgerRows::period());
    $administration = LedgerRows::administration(2);
    $other = LedgerRows::period(['administration_id' => $administration]);

    Schema::withoutForeignKeyConstraints(function () use ($entry, $administration, $other): void {
        $values = ['administration_id' => $administration, 'period_id' => $other];
        LedgerRows::assertRefused(fn () => DB::table('journal_entries')->where('id', $entry)->update($values), 'DATA-1:');
        LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, ['period_id' => $other]), 'DATA-1:');
        LedgerRows::assertRefused(fn () => DB::table('journal_lines')->insert(LedgerRows::line(999)), 'DATA-1:');

        // Orphaned lines must not end up in an entry of another administration with the same id.
        DB::table('journal_entries')->delete();
        LedgerRows::assertRefused(fn () => DB::table('journal_lines')->update(['description' => 'Other']), 'DATA-1:');
        LedgerRows::assertRefused(fn () => DB::table('journal_lines')->delete(), 'DATA-1:');
        LedgerRows::draft($other, [], ['id' => $entry, ...$values]);
        LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry), 'DATA-1:');
    });
})->skip(fn (): bool => ! in_array(LedgerRows::driver(), ['sqlite', 'mysql', 'mariadb'], true), 'Only the owner of a table can switch off its foreign keys here.');

it('does not read temporary tables with the same name on PostgreSQL', function (): void {
    $entry = LedgerRows::draft(LedgerRows::period(), [[100, 'EUR', 100]]);
    DB::statement('create temporary table journal_lines as select * from public.journal_lines');
    DB::table('journal_lines')->insert(['id' => 999, ...LedgerRows::line($entry, [-100, 'EUR', -100])]);

    expect(fn (): int => LedgerRows::finalize($entry))->toThrow('LED-1:');
    DB::statement('drop table pg_temp.journal_lines');
})->skip(fn (): bool => LedgerRows::driver() !== 'pgsql', 'MySQL and MariaDB do read them, see ADR-0002. SQLite and SQL Server never confuse the two.');

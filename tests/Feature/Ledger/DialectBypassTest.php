<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

// Ways around the triggers that only one database has.
$notMySql = fn (): bool => ! LedgerRows::isMySql();

it('refuses a delete that ignores errors or spans several tables (LED-2)', function (string $statement): void {
    LedgerRows::final(LedgerRows::period());

    LedgerRows::assertRefused(fn () => DB::delete($statement), 'LED-[28]:');
})->with([
    'delete ignore from journal_lines',
    'delete ignore from journal_entries',
    'delete ignore from periods',
    'delete l, e from journal_lines l join journal_entries e on e.id = l.journal_entry_id',
    'delete ignore e, l, p from journal_entries e join journal_lines l on l.journal_entry_id = e.id join periods p on p.id = e.period_id',
])->skip($notMySql, 'Only MySQL and MariaDB have these forms.');

it('tells currencies apart when sorting looks at a few bytes only (LED-1)', function (): void {
    $entry = LedgerRows::draft(LedgerRows::period(), [[100, 'EUR', 100], [-100, 'EUS', -100]]);
    DB::unprepared('set max_sort_length = 4');

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry), 'LED-1:');
})->skip($notMySql, 'Only MySQL and MariaDB have this setting.');

it('refuses a MERGE that touches a final entry in any of its branches (LED-2)', function (string $final): void {
    $period = LedgerRows::period();
    $entries = array_map(fn (string $branch): int => LedgerRows::draft($period), ['insert' => 'insert', 'update' => 'update', 'delete' => 'delete']);
    if ($final !== 'none') {
        LedgerRows::finalize($entries[$final]);
    }
    $administration = LedgerRows::administration();
    $updated = LedgerRows::firstLine($entries['update']);
    $deleted = LedgerRows::firstLine($entries['delete']);

    $merge = fn () => DB::statement("merge journal_lines as l
        using (values ({$updated}, {$entries['update']}), ({$deleted}, {$entries['delete']}), (0, {$entries['insert']})) as s (id, entry) on s.id = l.id
        when matched and s.id = {$deleted} then delete
        when matched then update set amount = l.amount + 1
        when not matched then insert (administration_id, journal_entry_id, amount, currency, base_amount) values ({$administration}, s.entry, 1, 'EUR', 1);");

    if ($final === 'none') {
        $merge();
        expect(DB::table('journal_lines')->count())->toBe(6);

        return;
    }
    LedgerRows::assertRefused($merge, 'LED-2:');
})->with(['insert', 'update', 'delete', 'none'])->skip(fn (): bool => LedgerRows::driver() !== 'sqlsrv', 'PostgreSQL has row triggers, for which a MERGE is three ordinary changes.');

it('compares with the operators of PostgreSQL itself (LED-2)', function (): void {
    $entry = LedgerRows::final(LedgerRows::period());
    DB::unprepared("create function public.never_equal(varchar, varchar) returns boolean language sql immutable as 'select false'");
    DB::unprepared('create operator public.= (leftarg = varchar, rightarg = varchar, function = public.never_equal)');
    // A new connection, because this one remembers which operators the triggers used.
    DB::purge();

    try {
        LedgerRows::assertRefused(fn () => DB::update("update journal_entries set status = 'draft', finalized_at = null where id = {$entry}"), 'LED-2:');
    } finally {
        DB::unprepared('drop function public.never_equal(varchar, varchar) cascade');
    }
})->skip(fn (): bool => LedgerRows::driver() !== 'pgsql', 'Only PostgreSQL has operators of its own making.');

<?php

declare(strict_types=1);

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

it('keeps a period with entries in place (LED-8)', function (Closure $attempt, array $reasons = []): void {
    $period = LedgerRows::period();
    LedgerRows::draft($period);

    LedgerRows::assertRefused(fn () => $attempt(DB::table('periods')->where('id', $period)), 'LED-8:', $reasons);
})->with([
    // SQL Server checks foreign keys before its triggers.
    'delete' => [fn (Builder $period): int => $period->delete(), ['sqlsrv' => 'REFERENCE constraint']],
    'start' => [fn (Builder $period): int => $period->update(['starts_on' => '2026-01-02'])],
    'end' => [fn (Builder $period): int => $period->update(['ends_on' => '2026-01-30'])],
    'fiscal year' => [fn (Builder $period): int => $period->update(['fiscal_year_id' => LedgerRows::otherFiscalYear()]), ['sqlsrv' => 'REFERENCE constraint']],
    'number' => [fn (Builder $period): int => $period->update(['number' => 31_000])],
    'only the administration' => [fn (Builder $period): int => $period->update(['administration_id' => LedgerRows::administration(2)]), ['sqlsrv' => 'constraint']],
    'administration' => [fn (Builder $period): int => $period->update(['administration_id' => LedgerRows::administration(2), 'fiscal_year_id' => LedgerRows::fiscalYear(LedgerRows::administration(2))]), ['sqlsrv' => 'REFERENCE constraint']],
]);

it('keeps a closed period in place, also without entries (LED-8)', function (Closure $attempt, array $reasons = []): void {
    $period = LedgerRows::period(['closed_at' => '2026-02-01 12:00:00']);

    LedgerRows::assertRefused(fn () => $attempt(DB::table('periods')->where('id', $period)), 'LED-8:', $reasons);
})->with([
    'delete' => [fn (Builder $period): int => $period->delete()],
    'start' => [fn (Builder $period): int => $period->update(['starts_on' => '2026-01-02'])],
    'end' => [fn (Builder $period): int => $period->update(['ends_on' => '2026-01-30'])],
    'fiscal year' => [fn (Builder $period): int => $period->update(['fiscal_year_id' => LedgerRows::otherFiscalYear()])],
    'number' => [fn (Builder $period): int => $period->update(['number' => 31_000])],
    'only the administration' => [fn (Builder $period): int => $period->update(['administration_id' => LedgerRows::administration(2)]), ['sqlsrv' => 'constraint']],
    'administration' => [fn (Builder $period): int => $period->update(['administration_id' => LedgerRows::administration(2), 'fiscal_year_id' => LedgerRows::fiscalYear(LedgerRows::administration(2))])],
    'reopen and change together' => [fn (Builder $period): int => $period->update(['closed_at' => null, 'ends_on' => '2026-01-30'])],
]);

it('closes and reopens a period with entries, and changes an empty one (LED-8)', function (): void {
    $used = LedgerRows::period();
    LedgerRows::final($used);
    $empty = LedgerRows::february();

    expect(DB::table('periods')->where('id', $used)->update(['closed_at' => '2026-02-01 12:00:00']))->toBe(1)
        ->and(DB::table('periods')->where('id', $used)->update(['closed_at' => null]))->toBe(1)
        ->and(DB::table('periods')->where('id', $empty)->update(['ends_on' => '2026-02-27']))->toBe(1)
        ->and(DB::table('periods')->where('id', $empty)->delete())->toBe(1);
});

it('keeps the moment a period was closed until it is reopened (LED-8)', function (): void {
    $period = DB::table('periods')->where('id', LedgerRows::period(['closed_at' => '2026-02-01 12:00:00']));

    LedgerRows::assertRefused(fn () => $period->update(['closed_at' => '2026-02-01 12:00:01']), 'LED-8:');
    // The same moment again is no change, for which MySQL and MariaDB count no rows.
    $period->update(['closed_at' => '2026-02-01 12:00:00']);
    expect($period->update(['closed_at' => null]))->toBe(1)
        ->and($period->update(['closed_at' => '2026-02-02 12:00:00']))->toBe(1);
});

it('corrects an entry of a closed period in the next one (LED-2, LED-8)', function (): void {
    $march = LedgerRows::period(['starts_on' => '2026-03-01', 'ends_on' => '2026-03-31']);
    $april = LedgerRows::period(['starts_on' => '2026-04-01', 'ends_on' => '2026-04-30']);
    $lines = [[25000, 'EUR', 25000], [5250, 'EUR', 5250], [-30250, 'EUR', -30250]];
    $reversal = array_map(fn (array $line): array => [-$line[0], $line[1], -$line[2]], $lines);

    LedgerRows::finalize($original = LedgerRows::draft($march, $lines, ['entry_date' => '2026-03-31']));
    DB::table('periods')->where('id', $march)->update(['closed_at' => '2026-04-01 09:00:00']);
    $stored = fn (): array => [DB::table('journal_entries')->find($original), DB::table('journal_lines')->where('journal_entry_id', $original)->orderBy('id')->get()->all()];
    $before = $stored();

    $late = LedgerRows::draft($march, $reversal, ['entry_date' => '2026-03-31']);
    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($late), 'LED-8: the period is closed');
    $accepted = LedgerRows::draft($april, $reversal, ['entry_date' => '2026-04-01']);

    expect(LedgerRows::finalize($accepted))->toBe(1)
        ->and($stored())->toEqual($before)
        ->and((int) DB::table('journal_lines')->whereIn('journal_entry_id', [$original, $accepted])->sum('amount'))->toBe(0);
});

it('refuses periods that overlap (LED-8)', function (string $start, string $end): void {
    LedgerRows::period(['closed_at' => '2026-02-01 12:00:00']);
    $later = LedgerRows::period(['starts_on' => '2026-04-01', 'ends_on' => '2026-04-30']);
    $dates = ['starts_on' => $start, 'ends_on' => $end];

    LedgerRows::assertRefused(fn (): int => LedgerRows::period($dates), 'LED-8:');
    LedgerRows::assertRefused(fn () => DB::table('periods')->where('id', $later)->update($dates), 'LED-8:');
})->with([
    'the same' => ['2026-01-01', '2026-01-31'],
    'last day' => ['2026-01-31', '2026-02-28'],
    'first day' => ['2025-12-01', '2026-01-01'],
    'inside' => ['2026-01-10', '2026-01-10'],
    'around' => ['2025-01-01', '2026-03-31'],
]);

it('refuses overlap within one statement (LED-8)', function (): void {
    $row = ['administration_id' => LedgerRows::administration(), 'fiscal_year_id' => LedgerRows::fiscalYear(), 'number' => 1, 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-31'];

    LedgerRows::assertRefused(fn () => DB::table('periods')->insert([$row, [...$row, 'number' => 2, 'starts_on' => '2026-01-31']]), 'LED-8:');
});

it('accepts periods that touch, and the same dates in another administration (LED-8)', function (): void {
    $administration = LedgerRows::administration(2);
    LedgerRows::period();
    LedgerRows::february();
    LedgerRows::period(['administration_id' => $administration]);

    LedgerRows::assertRefused(fn () => DB::table('periods')->where('administration_id', $administration)
        ->update(['administration_id' => LedgerRows::administration(), 'fiscal_year_id' => LedgerRows::fiscalYear()]), 'LED-8:');
    expect(DB::table('periods')->count())->toBe(3);
});

it('refuses a period that ends before it starts (LED-8)', function (): void {
    LedgerRows::assertRefused(fn (): int => LedgerRows::period(['ends_on' => '2025-12-31']), 'LED-8:');
    $period = LedgerRows::period(['ends_on' => '2026-01-01']);
    LedgerRows::assertRefused(fn () => DB::table('periods')->where('id', $period)->update(['ends_on' => '2025-12-31']), 'LED-8:');
});

it('belongs to an existing administration (DATA-1)', function (): void {
    LedgerRows::assertRefused(fn (): int => LedgerRows::period(['administration_id' => 999999, 'fiscal_year_id' => 999999]), 'DATA-1:', ['sqlsrv' => 'FOREIGN KEY constraint']);
});

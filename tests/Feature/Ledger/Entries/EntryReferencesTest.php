<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

// Two customers of one accountant, with the same codes and dates. The database itself keeps them apart, whatever wrote the row.
beforeEach(function (): void {
    foreach ([1, 2] as $number) {
        $administration = LedgerRows::administration($number);
        LedgerRows::draft(LedgerRows::period(['administration_id' => $administration]), values: ['administration_id' => $administration]);
    }
});

$ofAnother = '(?i)foreign key (same table )?constraint|DATA-1';
$draftOf = fn (int $owner): int => (int) DB::table('journal_entries')->where('administration_id', $owner)->value('id');
$mappingOf = fn (int $owner): array => ['administration_id' => $owner, 'account_id' => LedgerRows::account($owner), 'rgs_version' => '4.0', 'rgs_code' => 'WBedKanOka'];

$references = [
    'journal of an entry' => ['journal_entries', 'journal_id', fn (int $own): array => LedgerRows::entry($own), fn (int $owner): int => LedgerRows::journal($owner)],
    'period of an entry' => ['journal_entries', 'period_id', fn (int $own): array => LedgerRows::entry($own), LedgerRows::firstPeriod(...)],
    'fiscal year of an entry' => ['journal_entries', 'fiscal_year_id', fn (int $own): array => LedgerRows::entry($own), LedgerRows::fiscalYear(...)],
    'reversed entry' => ['journal_entries', 'reverses_entry_id', fn (int $own): array => LedgerRows::entry($own), $draftOf],
    'entry of a line' => ['journal_lines', 'journal_entry_id', fn (int $own): array => LedgerRows::line($draftOf($own), values: ['administration_id' => $own, 'line_no' => 99]), $draftOf],
    'account of a line' => ['journal_lines', 'account_id', fn (int $own): array => LedgerRows::line($draftOf($own), values: ['administration_id' => $own, 'line_no' => 99]), fn (int $owner): int => LedgerRows::account($owner)],
    'journal of a series' => ['journal_sequences', 'journal_id', LedgerRows::series(...), fn (int $owner): int => LedgerRows::journal($owner)],
    'fiscal year of a series' => ['journal_sequences', 'fiscal_year_id', LedgerRows::series(...), LedgerRows::fiscalYear(...)],
    'account of an RGS code' => ['account_rgs_mappings', 'account_id', $mappingOf, fn (int $owner): int => LedgerRows::account($owner)],
];

it('refuses a new row that refers to another administration (DATA-1)', function (string $table, string $column, Closure $row, Closure $reference) use ($ofAnother): void {
    [$own, $other] = [LedgerRows::administration(), LedgerRows::administration(2)];
    $row = $row($own);

    LedgerRows::assertRefused(fn (): bool => DB::table($table)->insert([...$row, $column => $reference($other)]), $ofAnother);
    // With its own reference the same row is fine, so only that was wrong.
    expect(DB::table($table)->insert([...$row, $column => $reference($own)]))->toBeTrue();
})->with($references);

it('refuses to point an existing row at another administration, or to move it there (DATA-1)', function (string $table, string $column, Closure $row, Closure $reference) use ($ofAnother): void {
    [$own, $other] = [LedgerRows::administration(), LedgerRows::administration(2)];
    $id = DB::table($table)->insertGetId($row($own));
    $stored = DB::table($table)->where('id', $id);

    LedgerRows::assertRefused(fn (): int => $stored->update([$column => $reference($other)]), $ofAnother);
    LedgerRows::assertRefused(fn (): int => $stored->update(['administration_id' => $other]), '(?i)constraint|DATA-1');
})->with($references);

it('keeps the period of an entry in its fiscal year, also within one administration (LED-8)', function (): void {
    $year = LedgerRows::otherFiscalYear();

    LedgerRows::assertRefused(fn (): int => DB::table('journal_entries')->where('administration_id', LedgerRows::administration())->update(['fiscal_year_id' => $year]), '(?i)foreign key constraint');
});

it('takes the same source, number and codes in two administrations (DATA-1, LED-7, LED-9)', function () use ($draftOf): void {
    foreach ([1, 2] as $number) {
        $entry = $draftOf(LedgerRows::administration($number));
        DB::table('journal_entries')->where('id', $entry)->update(['source_type' => 'bank', 'source_id' => '7']);

        expect(LedgerRows::finalize($entry))->toBe(1)->and((int) DB::table('journal_entries')->where('id', $entry)->value('number'))->toBe(1);
    }
});

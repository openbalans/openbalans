<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

// SQL Server checks foreign keys before its triggers, so there the key refuses a delete first.
$keyFirst = ['sqlsrv' => 'REFERENCE constraint'];

it('never changes or removes a final entry (LED-2)', function (Closure $attempt, array $reasons = []): void {
    $period = LedgerRows::period();
    $entry = LedgerRows::final($period);
    $draft = LedgerRows::draft($period);

    LedgerRows::assertRefused(fn () => $attempt($entry, $draft), 'LED-2:', $reasons);
})->with([
    'description' => [fn (int $entry): int => DB::table('journal_entries')->where('id', $entry)->update(['description' => 'Other'])],
    'same values' => [fn (int $entry): int => LedgerRows::finalize($entry)],
    'back to draft' => [fn (int $entry): int => LedgerRows::finalize($entry, ['status' => 'draft', 'finalized_at' => null])],
    'delete' => [fn (int $entry): int => DB::table('journal_entries')->where('id', $entry)->delete(), $keyFirst],
    'change a line' => [fn (int $entry): int => DB::table('journal_lines')->where('journal_entry_id', $entry)->update(['description' => 'Other'])],
    'flip all lines at once' => [fn (int $entry): int => DB::table('journal_lines')->where('journal_entry_id', $entry)->update(['amount' => DB::raw('-amount')])],
    'delete a line' => [fn (int $entry): int => DB::table('journal_lines')->where('id', LedgerRows::firstLine($entry))->delete()],
    'delete all lines' => [fn (): int => DB::table('journal_lines')->delete()],
    'add a line' => [fn (int $entry): bool => DB::table('journal_lines')->insert(LedgerRows::line($entry))],
    'add lines to a draft and a final entry' => [fn (int $entry, int $draft): bool => DB::table('journal_lines')->insert([LedgerRows::line($draft), LedgerRows::line($entry)])],
    'move a line out' => [fn (int $entry, int $draft): int => DB::table('journal_lines')->where('journal_entry_id', $entry)->update(['journal_entry_id' => $draft])],
    'move a line in' => [fn (int $entry, int $draft): int => DB::table('journal_lines')->where('journal_entry_id', $draft)->update(['journal_entry_id' => $entry])],
    'change drafts and final entries together' => [fn (): int => DB::table('journal_entries')->update(['description' => 'Other'])],
]);

it('leaves drafts free to change (LED-2)', function (): void {
    $period = LedgerRows::period();
    $entry = LedgerRows::draft($period);
    $other = LedgerRows::draft($period);

    expect(DB::table('journal_entries')->where('id', $entry)->update(['description' => 'Other']))->toBe(1)
        ->and(DB::table('journal_lines')->where('journal_entry_id', $entry)->update(['description' => 'Other', 'journal_entry_id' => $other]))->toBe(2)
        ->and(DB::table('journal_lines')->where('journal_entry_id', $other)->delete())->toBe(4)
        ->and(DB::table('journal_entries')->delete())->toBe(2)
        ->and(DB::table('periods')->delete())->toBe(1);
});

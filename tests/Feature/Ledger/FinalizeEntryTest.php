<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

it('accepts a balanced entry (LED-1)', function (array $lines): void {
    $entry = LedgerRows::draft(LedgerRows::period(), $lines);

    expect(LedgerRows::finalize($entry))->toBe(1)
        ->and(LedgerRows::status($entry))->toBe('final');
})->with([
    'two lines' => [[[100, 'EUR', 100], [-100, 'EUR', -100]]],
    'several lines' => [[[12100, 'EUR', 12100], [-10000, 'EUR', -10000], [-2100, 'EUR', -2100]]],
    'two currencies through a clearing account' => [[[11000, 'USD', 10000], [-11000, 'USD', -10000], [10000, 'EUR', 10000], [-10000, 'EUR', -10000]]],
    'an exchange difference only in the base amount' => [[[11000, 'USD', 10100], [-11000, 'USD', -10000], [0, 'USD', -100]]],
    // Amounts per line in cents, or in whole yen.
    'receipt in dollars with an exchange loss' => [[[100000, 'USD', 92507], [0, 'USD', 951], [-100000, 'USD', -93458]]],
    'buying dollars with bank costs' => [[[-187850, 'EUR', -187850], [500, 'EUR', 500], [187350, 'EUR', 187350], [200000, 'USD', 187350], [-200000, 'USD', -187350]]],
    'invoice in dollars paid in euros' => [[[46290, 'EUR', 46290], [-46290, 'EUR', -46290], [50000, 'USD', 46290], [0, 'USD', 222], [-50000, 'USD', -46512]]],
    'revaluation of a debt in yen' => [[[0, 'JPY', 1154], [0, 'JPY', -1154]]],
    'revaluation turned back' => [[[0, 'JPY', -1154], [0, 'JPY', 1154]]],
    'part payment with an exchange gain' => [[[30000, 'USD', 28436], [-30000, 'USD', -28302], [0, 'USD', -134]]],
    'very large amounts' => [[[9_000_000_000_000_000_000, 'EUR', 9_000_000_000_000_000_000], [-9_000_000_000_000_000_000, 'EUR', -9_000_000_000_000_000_000]]],
]);

it('refuses an unbalanced or empty entry (LED-1)', function (array $lines): void {
    $entry = LedgerRows::draft(LedgerRows::period(), $lines);

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry), 'LED-1:');
})->with([
    'no lines' => [[]],
    'one line' => [[[0, 'USD', 1]]],
    'one cent off' => [[[100, 'USD', 100], [-99, 'USD', -100]]],
    'base amount one cent off' => [[[100, 'USD', 100], [-100, 'USD', -99]]],
    'balanced only across currencies' => [[[100, 'EUR', 100], [-100, 'USD', -100]]],
    'base amount balanced only across currencies' => [[[110, 'USD', 100], [-110, 'USD', -99], [99, 'GBP', 99], [-99, 'GBP', -100]]],
]);

it('accepts exactly the balanced entries out of many random ones (LED-1)', function (): void {
    mt_srand(20260101);
    $period = LedgerRows::period();
    $seen = [0, 0];

    for ($case = 0; $case < 120; $case++) {
        $lines = [];
        foreach (array_slice(['CHF', 'USD', 'GBP'], 0, mt_rand(1, 3)) as $currency) {
            $amount = mt_rand(-5, 5);
            $base = $amount === 0 ? mt_rand(-5, 5) : ($amount <=> 0) * mt_rand(0, 5);
            $lines[] = [$amount, $currency, $base];
            $lines[] = [-$amount, $currency, -$base];
        }
        // Small disturbances, which sometimes cancel each other out.
        for ($change = mt_rand(0, 3); $change > 0; $change--) {
            $lines[array_rand($lines)][mt_rand(0, 1) * 2] += mt_rand(-1, 1);
        }

        // A line without amounts or with opposite signs is refused on its own.
        $lines = array_values(array_filter($lines, fn (array $line): bool => ($line[0] !== 0 || $line[2] !== 0) && ($line[0] <=> 0) * ($line[2] <=> 0) >= 0));

        $totals = [];
        foreach ($lines as [$amount, $currency, $base]) {
            $totals["{$currency} amount"] = ($totals["{$currency} amount"] ?? 0) + $amount;
            $totals["{$currency} base"] = ($totals["{$currency} base"] ?? 0) + $base;
        }
        $balanced = $lines !== [] && array_filter($totals) === [];
        $seen[(int) $balanced]++;

        $entry = LedgerRows::draft($period, $lines);
        $balanced
            ? LedgerRows::finalize($entry)
            : expect(fn (): int => LedgerRows::finalize($entry))->toThrow('LED-1:');

        expect(LedgerRows::status($entry))->toBe($balanced ? 'final' : 'draft', json_encode($lines, JSON_THROW_ON_ERROR));
    }

    expect(min($seen))->toBeGreaterThan(20);
});

it('checks every entry of an update that finalizes several (LED-1)', function (): void {
    $period = LedgerRows::period();
    LedgerRows::draft($period);
    $unbalanced = LedgerRows::draft($period, [[100, 'EUR', 100], [-99, 'EUR', -99]], ['journal_id' => LedgerRows::journal(code: 'VRK')]);

    LedgerRows::assertRefused(fn () => DB::table('journal_entries')->update(LedgerRows::finalValues($unbalanced)), 'LED-1:');
});

it('only creates drafts (LED-2)', function (array $values): void {
    $period = LedgerRows::period();

    LedgerRows::assertRefused(fn (): int => LedgerRows::draft($period, [], $values), 'LED-2:');
})->with([
    'final' => [['status' => 'final', 'posted_at' => '2026-02-01 12:00:00', 'number' => 1, 'approved_by' => 'user:2']],
    'unknown status' => [['status' => 'Draft']],
    'draft with a final date' => [['posted_at' => '2026-02-01 12:00:00']],
    'draft with a number' => [['number' => 1]],
    'approved draft' => [['approved_by' => 'user:2']],
]);

it('only knows the exact statuses draft and final (LED-2)', function (array $values): void {
    $entry = LedgerRows::draft(LedgerRows::period());

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, $values), 'LED-2:');
})->with([
    'other case' => [['status' => 'FINAL']],
    'trailing space' => [['status' => 'final ']],
    'unknown' => [['status' => 'posted']],
    'final without a date' => [['posted_at' => null]],
    'final without a number' => [['number' => null]],
    'final without who approved it' => [['approved_by' => null]],
    'final, approved by nobody' => [['approved_by' => '']],
    'draft with a number' => [['status' => 'draft', 'posted_at' => null, 'approved_by' => null]],
    'approved draft' => [['status' => 'draft', 'posted_at' => null, 'number' => null]],
]);

it('refuses to finalize outside an open period (LED-8)', function (array $period, array $values): void {
    $entry = LedgerRows::draft(LedgerRows::period($period));

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, $values), 'LED-8:');
})->with([
    'closed' => [['closed_at' => '2026-02-01 12:00:00'], []],
    'day before' => [[], ['entry_date' => '2025-12-31']],
    'day after' => [[], ['entry_date' => '2026-02-01']],
]);

it('accepts the first and last day of the period (LED-8)', function (string $date): void {
    $entry = LedgerRows::draft(LedgerRows::period(), values: ['entry_date' => $date]);
    LedgerRows::finalize($entry);

    expect(LedgerRows::status($entry))->toBe('final');
})->with(['2026-01-01', '2026-01-31']);

it('checks the new period when period and status change together (LED-8)', function (): void {
    $entry = LedgerRows::draft(LedgerRows::period());
    $closed = LedgerRows::february(['closed_at' => '2026-03-01 12:00:00']);

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, ['period_id' => $closed, 'entry_date' => '2026-02-15']), 'LED-8:');
});

it('accepts an entry again after the period is reopened (LED-8)', function (): void {
    $period = LedgerRows::period(['closed_at' => '2026-02-01 12:00:00']);
    $entry = LedgerRows::draft($period);
    DB::table('periods')->where('id', $period)->update(['closed_at' => null]);
    LedgerRows::finalize($entry);

    expect(LedgerRows::status($entry))->toBe('final');
});

it('only takes a currency code of three capitals (LED-3)', function (string $currency): void {
    $entry = LedgerRows::draft(LedgerRows::period());

    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->insert(LedgerRows::line($entry, [100, $currency, 100])), 'LED-3:');
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->update(['currency' => $currency]), 'LED-3:');
})->with(['eur', 'EU', 'E1R']);

it('refuses a line without any amount, but takes one with only a base amount (LED-1)', function (): void {
    $entry = LedgerRows::draft(LedgerRows::period());

    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->insert(LedgerRows::line($entry, [0, 'EUR', 0])), 'LED-1:');
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->update(['amount' => 0, 'base_amount' => 0]), 'LED-1:');

    expect(DB::table('journal_lines')->insert(LedgerRows::line($entry, [0, 'USD', -100])))->toBeTrue();
});

it('refuses a line that is debit in one amount and credit in the other (LED-1)', function (int $amount, int $base): void {
    $entry = LedgerRows::draft(LedgerRows::period());

    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->insert(LedgerRows::line($entry, [$amount, 'USD', $base])), 'LED-1:');
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->update(['amount' => $amount, 'base_amount' => $base]), 'LED-1:');
})->with([[1, -1], [-1, 1], [PHP_INT_MAX, -PHP_INT_MAX]]);

it('takes a line too small for a base amount (LED-1)', function (): void {
    $entry = LedgerRows::draft(LedgerRows::period(), [[1, 'JPY', 0], [-1, 'JPY', 0]]);

    expect(LedgerRows::finalize($entry))->toBe(1);
});

it('keeps lines, entries and periods within one administration (DATA-1)', function (): void {
    $key = 'foreign key constraint';
    $period = LedgerRows::period();
    $entry = LedgerRows::draft($period);
    $other = LedgerRows::administration(2);
    $foreign = LedgerRows::draft(LedgerRows::period(['administration_id' => $other]), values: ['administration_id' => $other]);

    LedgerRows::assertRefused(fn (): int => LedgerRows::draft($period, [], ['administration_id' => $other]), $key, ['sqlite' => 'FOREIGN KEY constraint', 'sqlsrv' => 'FOREIGN KEY constraint']);
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->insert(LedgerRows::line($entry, values: ['administration_id' => $other])), 'DATA-1:', ['sqlsrv' => 'FOREIGN KEY constraint']);
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->where('journal_entry_id', $entry)->update(['journal_entry_id' => $foreign]), 'DATA-1:', ['sqlsrv' => 'FOREIGN KEY constraint']);
    LedgerRows::assertRefused(fn () => DB::table('journal_entries')->where('id', $entry)->update(['administration_id' => $other]), 'DATA-1:', ['sqlsrv' => 'REFERENCE constraint|FOREIGN KEY constraint']);
});

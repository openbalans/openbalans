<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Accounts\BlockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\RemoveRgsCode;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\Entries\RateBasis;
use Openbalans\Core\Ledger\Actions\Journals\BlockJournal;
use Openbalans\Core\Ledger\Actions\Journals\CreateJournal;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Entries\RateFit;
use Openbalans\Core\Ledger\Entries\RateMargin;
use Openbalans\Core\Ledger\Entries\RateRules;
use Openbalans\Core\Ledger\Models\JournalLine;
use Tests\Support\Ledger\KeepsEntries;

pest()->use(KeepsEntries::class);

beforeEach(function (): void {
    $this->setUpEntries();
    $this->whenDrafting = fn (array $values): array => $this->refusedWith(DraftEntry::class, $this->entryInput($values));
    $this->whenPosting = fn (array $values): array => $this->refusedWith(PostEntry::class, $this->postInput($this->draft($values)));
});

$usd = ['rate' => '1.0700', 'rateBasis' => 'foreign_per_base', 'rateDate' => '2026-01-15', 'rateSource' => 'ecb'];

it('refuses a line that is wrong in itself, already in a draft (LED-3, LED-4, API-4)', function (array $line, string $refusal, string $field): void {
    $lines = [$this->euro('4500', 5), [...$this->euro('1600', 100), ...$line]];

    expect(($this->whenDrafting)(['lines' => $lines]))->toBe([$refusal, ["lines.1.{$field}" => $refusal]])
        ->and(DB::table('journal_entries')->count())->toBe(0);
})->with([
    'nothing at all' => [['amount' => 0, 'baseAmount' => 0], LedgerRefusal::LINE_WITHOUT_AMOUNT, 'amount'],
    'nothing at all, exchange difference' => [['amount' => 0, 'baseAmount' => 0, 'currency' => 'USD', 'kind' => 'exchange_difference'], LedgerRefusal::LINE_WITHOUT_AMOUNT, 'amount'],
    'only a base amount on an ordinary line' => [['amount' => 0, 'currency' => 'USD', ...$usd], LedgerRefusal::AMOUNT_DOES_NOT_FIT_LINE_KIND, 'amount'],
    'an amount on an exchange difference' => [['baseAmount' => 93, 'currency' => 'USD', 'kind' => 'exchange_difference', ...$usd], LedgerRefusal::AMOUNT_DOES_NOT_FIT_LINE_KIND, 'amount'],
    'an amount on a revaluation' => [['baseAmount' => 93, 'currency' => 'USD', 'kind' => 'revaluation', ...$usd], LedgerRefusal::AMOUNT_DOES_NOT_FIT_LINE_KIND, 'amount'],
    'euro with another base amount' => [['baseAmount' => 99], LedgerRefusal::BASE_AMOUNT_DIFFERS, 'baseAmount'],
    'exchange difference in euro' => [['amount' => 0, 'kind' => 'exchange_difference'], LedgerRefusal::BASE_AMOUNT_DIFFERS, 'baseAmount'],
    'debit and credit at once' => [['baseAmount' => -93, 'currency' => 'USD', ...$usd], LedgerRefusal::BASE_AMOUNT_HAS_OTHER_SIGN, 'baseAmount'],
    'one cent debit, one cent credit' => [['amount' => 1, 'baseAmount' => -1, 'currency' => 'USD', ...$usd], LedgerRefusal::BASE_AMOUNT_HAS_OTHER_SIGN, 'baseAmount'],
    'one cent credit, one cent debit' => [['amount' => -1, 'baseAmount' => 1, 'currency' => 'USD', ...$usd], LedgerRefusal::BASE_AMOUNT_HAS_OTHER_SIGN, 'baseAmount'],
    'an amount that cannot be reversed' => [['amount' => PHP_INT_MIN, 'baseAmount' => PHP_INT_MIN], LedgerRefusal::AMOUNT_TOO_LARGE, 'amount'],
    'a base amount that cannot be reversed' => [['amount' => -5, 'baseAmount' => PHP_INT_MIN, 'currency' => 'USD', ...$usd], LedgerRefusal::AMOUNT_TOO_LARGE, 'baseAmount'],
    'unknown currency' => [['currency' => 'ZZZ'], LedgerRefusal::CURRENCY_UNKNOWN, 'currency'],
    'currency in lowercase' => [['currency' => 'eur'], LedgerRefusal::CURRENCY_UNKNOWN, 'currency'],
    'euro with a rate' => [$usd, LedgerRefusal::RATE_NOT_ALLOWED, 'rate'],
    'euro with a source of a rate' => [['rateSource' => 'ecb'], LedgerRefusal::RATE_NOT_ALLOWED, 'rate'],
    'no rate' => [['baseAmount' => 93, 'currency' => 'USD'], LedgerRefusal::RATE_INCOMPLETE, 'rate'],
    'no basis' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rateBasis' => null], LedgerRefusal::RATE_INCOMPLETE, 'rate'],
    'no date of the rate' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rateDate' => null], LedgerRefusal::RATE_INCOMPLETE, 'rate'],
    'no source of the rate' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rateSource' => null], LedgerRefusal::RATE_INCOMPLETE, 'rate'],
    'half a rate on an exchange difference' => [['amount' => 0, 'currency' => 'USD', 'kind' => 'exchange_difference', 'rate' => '1.07'], LedgerRefusal::RATE_INCOMPLETE, 'rate'],
    'rate of zero' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rate' => '0.00'], LedgerRefusal::RATE_INVALID, 'rate'],
    'negative rate' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rate' => '-1.07'], LedgerRefusal::RATE_INVALID, 'rate'],
    'rate in words' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rate' => 'one'], LedgerRefusal::RATE_INVALID, 'rate'],
    'rate with a comma' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rate' => '1,07'], LedgerRefusal::RATE_INVALID, 'rate'],
    'thirteen decimals' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rate' => '1.0700000000001'], LedgerRefusal::RATE_INVALID, 'rate'],
    'thirteen digits before the point' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rate' => '1000000000000'], LedgerRefusal::RATE_INVALID, 'rate'],
    'a date of the rate that does not exist' => [['baseAmount' => 93, 'currency' => 'USD', ...$usd, 'rateDate' => '2026-02-30'], LedgerRefusal::RATE_INVALID, 'rateDate'],
    'base amount that does not fit the rate' => [['baseAmount' => 95, 'currency' => 'USD', ...$usd], LedgerRefusal::BASE_AMOUNT_DOES_NOT_FIT_RATE, 'baseAmount'],
]);

it('takes whole numbers only, and text for a rate (LED-3, LED-4)', function (array $line, array $fields): void {
    expect(($this->whenDrafting)(['lines' => [[...$this->euro('4500', 5), ...$line]]]))->toBe([Refused::INVALID_INPUT, $fields]);
})->with([
    'fraction' => [['amount' => 10.5], ['lines.0.amount' => 'wrong_type']],
    'fraction as text' => [['baseAmount' => '10.5'], ['lines.0.baseAmount' => 'wrong_type']],
    'too large' => [['amount' => '9223372036854775808'], ['lines.0.amount' => 'wrong_type']],
    'rate as a number' => [['rate' => 1.07], ['lines.0.rate' => 'wrong_type']],
]);

it('refuses an entry that is not complete, when it is posted (LED-1)', function (Closure $lines, string $refusal): void {
    expect(($this->whenPosting)(['lines' => $lines->call($this)]))->toBe([$refusal, ['lines' => $refusal]])
        ->and(DB::table('journal_entries')->value('status'))->toBe('draft')
        ->and(DB::table('journal_sequences')->count())->toBe(0);
})->with([
    'no lines' => [fn (): array => [], LedgerRefusal::TOO_FEW_LINES],
    'one line' => [fn (): array => [$this->euro('4500', 5)], LedgerRefusal::TOO_FEW_LINES],
    'one cent off' => [fn (): array => [$this->euro('4500', 5), $this->euro('1600', -4)], LedgerRefusal::ENTRY_NOT_BALANCED],
    // Each line fits its rate within half a cent, so only the balance is wrong.
    'off in one currency, right in euro' => [fn (): array => [$this->foreign('4500', 10000, 100, '100'), $this->foreign('1600', -10001, -100, '100')], LedgerRefusal::ENTRY_NOT_BALANCED],
    'right in the currency, off in euro' => [fn (): array => [$this->foreign('4500', 10050, 101, '100'), $this->foreign('1600', -10050, -100, '100')], LedgerRefusal::ENTRY_NOT_BALANCED],
    'right only over the currencies together' => [fn (): array => [$this->euro('4500', 9346), $this->foreign('1600', -10000, -9346)], LedgerRefusal::ENTRY_NOT_BALANCED],
    'larger than fits in an integer' => [fn (): array => [$this->euro('4500', PHP_INT_MAX), $this->euro('4500', PHP_INT_MAX), $this->euro('1600', -2)], LedgerRefusal::ENTRY_NOT_BALANCED],
    'something left on 1190' => [fn (): array => [$this->euro('1100', -9346), $this->euro('1190', 9346), $this->foreign('1110', 10000, 9346), $this->foreign('1600', -10000, -9346)], LedgerRefusal::CURRENCY_EXCHANGE_NOT_ZERO],
]);

it('refuses an entry that does not fit the books, also when that changed after drafting (LED-8)', function (array $values, Closure $change, string $refusal, string $field): void {
    $draft = $this->draft($values);
    $change->call($this);
    $answer = [$refusal, [$field => $refusal]];

    expect($this->refusedWith(PostEntry::class, $this->postInput($draft)))->toBe($answer)
        ->and(($this->whenDrafting)($values))->toBe($answer)
        ->and(DB::table('journal_entries')->where('status', 'final')->count())->toBe(0);
})->with([
    'closed period' => [[], fn () => DB::table('periods')->where('number', 1)->update(['closed_at' => '2026-02-01 12:00:00']), LedgerRefusal::PERIOD_CLOSED, 'entryDate'],
    'blocked journal' => [[], fn () => $this->ask($this->bram, BlockJournal::class, ['journal' => $this->journalId('MEM')]), LedgerRefusal::JOURNAL_BLOCKED, 'journal'],
    'blocked account' => [[], fn () => $this->ask($this->bram, BlockAccount::class, ['account' => $this->accountId('1520')]), LedgerRefusal::ACCOUNT_BLOCKED, 'lines.1.account'],
    'no RGS code' => [[], fn () => $this->ask($this->bram, RemoveRgsCode::class, ['account' => $this->accountId('1600'), 'version' => '3.9']), LedgerRefusal::ACCOUNT_WITHOUT_RGS_CODE, 'lines.2.account'],
    'an empty RGS code' => [[], fn () => DB::table('account_rgs_mappings')->where('account_id', DB::table('accounts')->where('uuid', $this->accountId('1600'))->value('id'))->update(['rgs_code' => '']), LedgerRefusal::ACCOUNT_WITHOUT_RGS_CODE, 'lines.2.account'],
]);

it('checks a stored line again when posting, whatever changed it (LED-3)', function (): void {
    $draft = $this->draft(['lines' => [$this->foreign('4500', 10000, 9346), $this->foreign('1600', -10000, -9346)]]);
    DB::table('journal_lines')->where('line_no', 2)->update(['currency_exponent' => 3]);

    expect($this->refusedWith(PostEntry::class, $this->postInput($draft)))->toBe([LedgerRefusal::CURRENCY_EXPONENT_DIFFERS, ['lines.1.currency' => LedgerRefusal::CURRENCY_EXPONENT_DIFFERS]]);
});

it('keeps a bank or cash account in the currency of its journal, in every journal', function (string $journal, array $line, bool $fits): void {
    $this->ask($this->bram, CreateJournal::class, ['code' => 'USD', 'name' => 'Bank USD', 'type' => 'bank', 'account' => $this->accountId('1110'), 'currency' => 'USD']);
    $line = $line[1] === 'EUR' ? $this->euro($line[0], 10000) : $this->foreign($line[0], 10000, 9346);
    $values = ['journal' => $this->journalId($journal), 'lines' => [$line]];

    $fits
        ? expect($this->draft($values)->lines)->toHaveCount(1)
        : expect(($this->whenDrafting)($values))->toBe([LedgerRefusal::CURRENCY_DOES_NOT_FIT_JOURNAL, ['lines.0.currency' => LedgerRefusal::CURRENCY_DOES_NOT_FIT_JOURNAL]]);
})->with([
    ['USD', ['1110', 'USD'], true], ['USD', ['1110', 'EUR'], false], ['MEM', ['1110', 'EUR'], false], ['BNK', ['1100', 'USD'], false], ['BNK', ['1110', 'USD'], true], ['USD', ['4500', 'EUR'], true],
]);

it('follows a blocked journal only when it has entries', function (): void {
    $lines = ['lines' => [$this->foreign('1100', 10000, 9346)]];
    $block = fn () => $this->ask($this->bram, BlockJournal::class, ['journal' => $this->journalId('BNK')]);
    $block();
    expect($this->draft($lines)->lines)->toHaveCount(1);

    DB::table('journal_entries')->update(['journal_id' => DB::table('journals')->where('administration_id', $this->a->id)->where('code', 'BNK')->value('id')]);
    expect(($this->whenDrafting)($lines)[0])->toBe(LedgerRefusal::CURRENCY_DOES_NOT_FIT_JOURNAL);
});

it('keeps the opening journal for the opening balance', function (): void {
    expect(($this->whenDrafting)(['journal' => $this->journalId('BEG')]))->toBe([LedgerRefusal::JOURNAL_ONLY_FOR_OPENING, ['journal' => LedgerRefusal::JOURNAL_ONLY_FOR_OPENING]]);
});

it('takes dates that exist, in a fiscal year', function (array $values, array $answer): void {
    expect(($this->whenDrafting)($values))->toBe($answer);
})->with([
    'before the first year' => [['entryDate' => '2025-12-31'], [LedgerRefusal::NO_FISCAL_YEAR, ['entryDate' => LedgerRefusal::NO_FISCAL_YEAR]]],
    'after the last year' => [['entryDate' => '2027-01-01'], [LedgerRefusal::NO_FISCAL_YEAR, ['entryDate' => LedgerRefusal::NO_FISCAL_YEAR]]],
    'no such day' => [['entryDate' => '2026-02-30'], [Refused::INVALID_INPUT, ['entryDate' => 'invalid']]],
    'no such document date' => [['documentDate' => '15-01-2026'], [Refused::INVALID_INPUT, ['documentDate' => 'invalid']]],
]);

it('has a limit to the number of lines', function (): void {
    expect(($this->whenDrafting)(['lines' => array_fill(0, 501, $this->euro('4500', 1))]))->toBe([Refused::INVALID_INPUT, ['lines' => 'too_long']]);

    $lines = [...array_fill(0, 499, $this->euro('4500', 1)), $this->euro('1600', -499)];
    expect($this->posted(['lines' => $lines])->lines)->toHaveCount(500);
});

// B8 rounds the total and the VAT on their own and gives the rest by largest remainder, so each line is rounded down or up.
// With mixed signs the remainder can exceed the lines, and then one line takes the rest (ADR-0014).
it('allows each line less than a cent, and one line per currency the rest, between rate and base amount (LED-4)', function (int $amount, int $digits, string $rate, string $basis, int $lines, int $first, array $fits): void {
    $fit = fn (int $sign, int $base): RateFit => RateRules::fit(new JournalLine([
        'amount' => $sign * $amount, 'currency_exponent' => $digits, 'base_amount' => $sign * $base, 'rate' => $rate, 'rate_basis' => RateBasis::from($basis),
    ]), $lines);

    foreach ([1, -1] as $sign) {
        expect(array_map(fn (int $base): RateFit => $fit($sign, $base), range($first, $first + count($fits) - 1)))->toBe($fits);
    }
})->with([
    // 31.1379... euro.
    'one line' => [3333, 2, '1.0704', 'foreign_per_base', 1, 3113, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::DoesNotFit]],
    'two lines, each at most half a cent' => [3333, 2, '1.0704', 'foreign_per_base', 2, 3113, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::DoesNotFit]],
    'three lines' => [3333, 2, '1.0704', 'foreign_per_base', 3, 3112, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::Rounded, RateFit::DoesNotFit]],
    'exactly a cent over three lines' => [1000, 2, '10', 'foreign_per_base', 3, 98, [RateFit::DoesNotFit, RateFit::TakesRest, RateFit::Rounded, RateFit::TakesRest, RateFit::DoesNotFit]],
    'four lines' => [3333, 2, '1.0704', 'foreign_per_base', 4, 3112, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::Rounded, RateFit::TakesRest, RateFit::DoesNotFit]],
    'five lines' => [3333, 2, '1.0704', 'foreign_per_base', 5, 3111, [RateFit::DoesNotFit, RateFit::TakesRest, RateFit::Rounded, RateFit::Rounded, RateFit::TakesRest, RateFit::DoesNotFit]],
    'exactly half a cent' => [1005, 2, '10', 'foreign_per_base', 1, 99, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::Rounded, RateFit::DoesNotFit]],
    'no decimals' => [150000, 0, '172.87', 'foreign_per_base', 1, 86769, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::DoesNotFit]],
    'three decimals' => [125500, 3, '3.0450', 'base_per_foreign', 1, 38214, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::DoesNotFit]],
    'four decimals' => [1234567, 4, '1.234567', 'foreign_per_base', 1, 9999, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::DoesNotFit]],
    'four decimals, the other way' => [1000000, 4, '40.123456', 'base_per_foreign', 1, 401234, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::DoesNotFit]],
    // One cent is ten euro cents, so one euro cent off is already too much.
    'a currency worth more than the euro' => [1, 2, '0.1', 'foreign_per_base', 1, 9, [RateFit::DoesNotFit, RateFit::Rounded, RateFit::DoesNotFit]],
]);

it('counts the lines with an amount in a currency to know the margin of each (LED-4)', function (): void {
    $line = fn (int $amount, int $base): JournalLine => new JournalLine([
        'amount' => $amount, 'currency' => 'USD', 'currency_exponent' => 2, 'base_amount' => $base, 'rate' => '10', 'rate_basis' => RateBasis::ForeignPerBase,
    ]);
    // 0.8 cent off: too much with two lines, within the margin with three.
    $allows = fn (array $lines): bool => new RateMargin(collect($lines))->allows($line(1008, 100));

    expect($allows([$line(1008, 100), $line(-1008, -100), $line(0, 5)]))->toBeFalse()
        ->and($allows([$line(1008, 100), $line(1, 0), $line(-1009, -100)]))->toBeTrue();
});

it('lets only one line per currency take the rest of the rounding (LED-4)', function (Closure $lines, string $field): void {
    expect(($this->whenDrafting)(['lines' => $lines->call($this)]))->toBe([LedgerRefusal::BASE_AMOUNT_DOES_NOT_FIT_RATE, [$field => LedgerRefusal::BASE_AMOUNT_DOES_NOT_FIT_RATE]])
        ->and(DB::table('journal_entries')->count())->toBe(0);
})->with([
    // 934.579... on both lines is 0.88 cent off, more than half a cent with two lines.
    'example 10, rounded down on both lines' => [fn (): array => [$this->foreign('1300', 100000, 93457), $this->foreign('8030', -100000, -93457)], 'lines.0.baseAmount'],
    'two lines more than a cent off' => [fn (): array => [
        $this->foreign('4500', 988, 100, '10'), $this->foreign('4400', 988, 100, '10'),
        $this->foreign('1600', -662, -67, '10'), $this->foreign('1600', -662, -67, '10'), $this->foreign('1600', -652, -66, '10'),
    ], 'lines.1.baseAmount'],
    'a rest in each currency is fine, two in one is not' => [fn (): array => [
        $this->foreign('4500', 988, 100, '10', 'GBP'), $this->foreign('1600', -326, -33, '10', 'GBP'), $this->foreign('1600', -326, -33, '10', 'GBP'), $this->foreign('1600', -336, -34, '10', 'GBP'),
        $this->foreign('4500', 988, 100, '10'), $this->foreign('4400', 988, 100, '10'),
        $this->foreign('1600', -662, -67, '10'), $this->foreign('1600', -662, -67, '10'), $this->foreign('1600', -652, -66, '10'),
    ], 'lines.5.baseAmount'],
]);

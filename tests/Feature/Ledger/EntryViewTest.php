<?php

declare(strict_types=1);

use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Ledger\Actions\Entries\EntryKind;
use Openbalans\Core\Ledger\Actions\Entries\EntryOutput;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\Entries\LineKind;
use Openbalans\Core\Ledger\Actions\Entries\LineOutput;
use Openbalans\Core\Ledger\Actions\Entries\OriginOutput;
use Openbalans\Core\Ledger\Actions\Entries\RateBasis;
use Openbalans\Core\Ledger\Actions\Entries\SourceOutput;
use Openbalans\Core\Ledger\Http\EntryView;

// Invented entries, made as the actions give them, without a database.
beforeEach(function (): void {
    $this->line = fn (string $code, int $base, string $currency = 'EUR', ?int $amount = null, int $exponent = 2, LineKind $kind = LineKind::Ordinary, array $rate = [null, null, null, null], ?string $description = null): LineOutput => new LineOutput(
        1, "account-{$code}", $code, $kind, $amount ?? $base, $currency, $exponent, $base, ...[...$rate, $description],
    );
    $this->entry = fn (array $lines, EntryStatus $status = EntryStatus::Draft, ?string $proposedBy = null): EntryOutput => new EntryOutput(
        'entry', $status, EntryKind::Ordinary, null, 'journal', 'year', '2026-12-16', null, 'Verzonnen', new SourceOutput('manual', 'entry', '1', '1', null, null),
        new OriginOutput('user:1', $proposedBy, null, 'screen'), null, null, $lines, str_repeat('0', 64),
    );
    $this->accounts = ['account-1000' => ['code' => '1000', 'name' => 'Kas'], 'account-8110' => ['code' => '8110', 'name' => 'Omzet'], 'account-1510' => ['code' => '1510', 'name' => 'Btw']];
    $this->view = fn (array $lines, string $base = 'EUR'): EntryView => EntryView::of(($this->entry)($lines), $this->accounts, ['journal' => 'Kas'], Currency::of($base));
});

it('tells the state as the list and the detail show it (UX-4)', function (): void {
    expect([
        EntryView::state(EntryStatus::Draft, null), EntryView::state(EntryStatus::Draft, 'ai:agent-1'),
        EntryView::state(EntryStatus::Final, 'ai:agent-1'), EntryView::state(EntryStatus::Final, null),
    ])->toBe(['draft', 'proposal', 'final', 'final'])
        ->and(EntryView::of(($this->entry)([], EntryStatus::Draft, 'ai:agent-1'), [], [], Currency::of('EUR'))->state)->toBe('proposal');
});

it('puts the side with one line last, as what the entry is about', function (): void {
    $sale = ($this->view)([($this->line)('1000', 51230), ($this->line)('8110', -47000), ($this->line)('1510', -4230)]);

    expect([$sale->parts, $sale->counter])->toBe([
        [['name' => 'Omzet', 'amount' => '47000'], ['name' => 'Btw', 'amount' => '4230']],
        [['name' => 'Kas', 'amount' => '51230']],
    ])->and([$sale->total, $sale->credit, $sale->exponent, $sale->journal, $sale->imbalance])->toBe(['51230', '51230', 2, 'Kas', null])
        ->and($sale->lines[1])->toBe(['code' => '8110', 'name' => 'Omzet', 'debit' => null, 'credit' => '47000', 'description' => null, 'foreign' => null]);
});

it('keeps debit first when both sides have as many lines', function (): void {
    $view = ($this->view)([($this->line)('1000', 100), ($this->line)('8110', -100)]);

    expect([$view->parts, $view->counter, $view->imbalance])->toBe([[['name' => 'Kas', 'amount' => '100']], [['name' => 'Omzet', 'amount' => '100']], null]);
});

it('shows one side alone when the other is empty, and leaves out lines of zero', function (): void {
    $view = ($this->view)([($this->line)('1000', 100), ($this->line)('8110', 0)]);

    expect([$view->parts, $view->counter, $view->credit])->toBe([[['name' => 'Kas', 'amount' => '100']], [], '0'])
        ->and($view->lines[1])->toMatchArray(['debit' => null, 'credit' => null]);
});

it('names an account and journal that the lists do not hold by code and nothing', function (): void {
    $view = EntryView::of(($this->entry)([($this->line)('4500', 5), ($this->line)('1600', -5)]), [], [], Currency::of('EUR'));

    expect([$view->lines[0]['name'], $view->journal])->toBe(['4500', '']);
});

it('explains what keeps an entry from being posted (LED-1, UX-5)', function (array $lines, ?array $imbalance): void {
    expect(($this->view)(array_map(fn (array $line): LineOutput => ($this->line)(...$line), $lines))->imbalance)->toBe($imbalance);
})->with([
    'no lines' => [[], ['refusal' => 'too_few_lines']],
    'one line' => [[['1000', 0]], ['refusal' => 'too_few_lines']],
    'two lines in balance' => [[['1000', 9], ['8110', -9]], null],
    'debit higher' => [[['1000', 18174500], ['8110', -18174491]], [
        'refusal' => 'entry_not_balanced', 'debit' => '18174500', 'credit' => '18174491', 'difference' => '9', 'higher' => 'debit', 'currency' => 'EUR', 'exponent' => 2,
    ]],
    'credit higher' => [[['1000', 5], ['8110', -3], ['1510', -4]], [
        'refusal' => 'entry_not_balanced', 'debit' => '5', 'credit' => '7', 'difference' => '2', 'higher' => 'credit', 'currency' => 'EUR', 'exponent' => 2,
    ]],
    'beyond an integer' => [[['1000', PHP_INT_MAX], ['1000', PHP_INT_MAX], ['8110', -PHP_INT_MAX]], [
        'refusal' => 'entry_not_balanced', 'debit' => '18446744073709551614', 'credit' => '9223372036854775807', 'difference' => '9223372036854775807',
        'higher' => 'debit', 'currency' => 'EUR', 'exponent' => 2,
    ]],
    'in the own currency' => [[['1000', 100, 'JPY', 150, 0], ['8110', -100, 'JPY', -140, 0]], [
        'refusal' => 'entry_not_balanced', 'debit' => '150', 'credit' => '140', 'difference' => '10', 'higher' => 'debit', 'currency' => 'JPY', 'exponent' => 0,
    ]],
    'in euro only' => [[['1000', 100, 'USD', 107], ['8110', -101, 'USD', -107]], [
        'refusal' => 'entry_not_balanced', 'debit' => '100', 'credit' => '101', 'difference' => '1', 'higher' => 'credit', 'currency' => 'EUR', 'exponent' => 2,
    ]],
    'each currency in balance' => [[['1000', 100, 'USD', 107], ['8110', -100, 'USD', -107], ['1000', 5], ['8110', -5]], null],
    'currency exchange not at zero, as posting checks it' => [[['1190', 100], ['1000', -100]], ['refusal' => 'currency_exchange_not_zero']],
    'the second currency' => [[['1000', 100, 'USD', 107], ['8110', -100, 'USD', -107], ['1000', 5], ['8110', -4]], [
        'refusal' => 'entry_not_balanced', 'debit' => '5', 'credit' => '4', 'difference' => '1', 'higher' => 'debit', 'currency' => 'EUR', 'exponent' => 2,
    ]],
]);

it('names who asked by kind, and a person by name only while a member (AUD-1)', function (?string $requester, array $who): void {
    expect(EntryView::who($requester, [5 => 'Bram']))->toBe($who);
})->with([
    'member' => ['user:5', ['kind' => 'user', 'name' => 'Bram']],
    'no member now' => ['user:6', ['kind' => 'user', 'name' => null]],
    'agent' => ['ai:agent-1', ['kind' => 'ai', 'name' => null]],
    'api key' => ['api_key:3', ['kind' => 'api_key', 'name' => null]],
    'system' => ['system:5', ['kind' => 'system', 'name' => null]],
    'guest' => ['guest:guest', ['kind' => 'guest', 'name' => null]],
    'nobody' => [null, ['kind' => 'unknown', 'name' => null]],
    'unreadable' => ['someone', ['kind' => 'unknown', 'name' => null]],
]);

it('gives each line its own text, and its own currency and rate when not in euro (AI-1)', function (): void {
    $view = ($this->view)([
        ($this->line)('1000', 1000, 'USD', 1070, 2, LineKind::Ordinary, ['1.0700', RateBasis::ForeignPerBase, '2026-01-15', 'ecb'], 'Licentie'),
        ($this->line)('8110', -995, 'USD', -1070, 2, LineKind::Ordinary, ['1.0700', RateBasis::BasePerForeign, '2026-01-15', 'ecb']),
        ($this->line)('9120', -5, 'USD', 0, 2, LineKind::ExchangeDifference),
        ($this->line)('1510', 0),
        ($this->line)('1690', 7, 'USD', 0, 2, LineKind::Revaluation, ['1.0555', RateBasis::ForeignPerBase, '2026-12-31', 'ecb']),
        ($this->line)('9100', -7, 'USD', 0, 2, LineKind::ExchangeDifference, ['1.0555', RateBasis::ForeignPerBase, '2026-12-31', 'ecb']),
    ]);

    $revalued = ['amount' => null, 'currency' => 'USD', 'exponent' => 2, 'rate' => '1.0555', 'basis' => 'foreign_per_base', 'rateDate' => '2026-12-31', 'rateSource' => 'ecb'];

    expect(array_column($view->lines, 'description'))->toBe(['Licentie', null, null, null, null, null])
        ->and(array_column($view->lines, 'foreign'))->toBe([
            ['amount' => '1070', 'currency' => 'USD', 'exponent' => 2, 'rate' => '1.0700', 'basis' => 'foreign_per_base', 'rateDate' => '2026-01-15', 'rateSource' => 'ecb'],
            ['amount' => '1070', 'currency' => 'USD', 'exponent' => 2, 'rate' => '1.0700', 'basis' => 'base_per_foreign', 'rateDate' => '2026-01-15', 'rateSource' => 'ecb'],
            // Without a rate there is nothing in its own currency to show.
            null,
            null,
            $revalued,
            $revalued,
        ])->and($view->imbalance)->toBeNull();
});

it('works in the base currency of the administration, not in a fixed one (LED-3)', function (): void {
    $view = ($this->view)([
        ($this->line)('1000', 1070, 'USD', 1070),
        ($this->line)('8110', -1000, 'EUR', -1070, 2, LineKind::Ordinary, ['1.0700', RateBasis::ForeignPerBase, '2026-01-15', 'ecb']),
    ], 'USD');

    expect([$view->currency, $view->exponent, $view->total])->toBe(['USD', 2, '1070'])
        ->and(array_column($view->lines, 'foreign'))->toBe([
            null,
            ['amount' => '1070', 'currency' => 'EUR', 'exponent' => 2, 'rate' => '1.0700', 'basis' => 'foreign_per_base', 'rateDate' => '2026-01-15', 'rateSource' => 'ecb'],
        ]);
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Accounts\BlockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\UnblockAccount;
use Openbalans\Core\Ledger\Actions\Journals\BlockJournal;
use Openbalans\Core\Ledger\Actions\Journals\CreateJournal;
use Openbalans\Core\Ledger\Actions\Journals\JournalList;
use Openbalans\Core\Ledger\Actions\Journals\JournalOutput;
use Openbalans\Core\Ledger\Actions\Journals\JournalType;
use Openbalans\Core\Ledger\Actions\Journals\ListJournals;
use Openbalans\Core\Ledger\Actions\Journals\UnblockJournal;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Ledger\KeepsBooks;

pest()->use(KeepsBooks::class);

beforeEach(function (): void {
    $this->setUpBooks();
    $this->bank = $this->account();
    $this->bankJournal = fn (array $values = []): array => ['code' => 'BNK', 'name' => 'Bank', 'type' => 'bank', 'account' => $this->bank->id, 'currency' => 'EUR', ...$values];
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $general = $this->journal();
    app(CurrentAdministration::class)->set($this->a->id);
    $output = fn (bool $isBlocked): JournalOutput => new JournalOutput($general->id, 'MEM', 'Memoriaal', JournalType::General, null, null, $isBlocked);

    SameEverywhere::prove(ListJournals::class, [], new JournalList([$output(false)]));
    SameEverywhere::prove(CreateJournal::class, ($this->bankJournal)(), new JournalOutput('', 'BNK', 'Bank', JournalType::Bank, $this->bank->id, 'EUR', false), generated: ['id']);
    SameEverywhere::prove(BlockJournal::class, ['journal' => $general->id], $output(true));
    SameEverywhere::prove(CreateJournal::class, ['code' => 'mem', 'name' => 'Memo', 'type' => 'general'], new Refused(LedgerRefusal::CODE_TAKEN, ['code' => LedgerRefusal::CODE_TAKEN]));
    SameEverywhere::prove(UnblockJournal::class, ['journal' => $general->id], $output(false));
});

it('creates a journal and logs it (AUD-1)', function (): void {
    $journal = $this->journal(($this->bankJournal)(['code' => 'usd', 'currency' => 'USD']));

    expect($this->lastLogged())->toBe(['journals.create', 'journal', $journal->id, [
        'code' => ['old' => null, 'new' => 'USD'], 'name' => ['old' => null, 'new' => 'Bank'], 'type' => ['old' => null, 'new' => 'bank'],
        'account' => ['old' => null, 'new' => $this->bank->id], 'currency' => ['old' => null, 'new' => 'USD'],
    ]])->and($this->ask($this->dina, ListJournals::class)->journals)->toEqual([$journal])
        ->and($this->lastLogged())->toBe(['journals.list', 'administration', (string) $this->a->id, null]);
});

it('lists journals by code', function (): void {
    foreach (['J10', 'J9', 'A'] as $code) {
        $this->journal(['code' => $code]);
    }

    $journals = $this->ask($this->dina, ListJournals::class)->journals;

    expect(array_column($journals, 'code'))->toBe(['A', 'J9', 'J10'])->and(array_is_list($journals))->toBeTrue();
});

it('gives a bank or cash journal one account and one currency, and the others neither', function (string $type, array $values, array $fields): void {
    $input = array_filter(($this->bankJournal)(['type' => $type, ...$values]), fn (?string $value): bool => $value !== null);

    expect($this->refusedWith(CreateJournal::class, $input))->toBe([Refused::INVALID_INPUT, $fields]);
})->with([
    'bank without both' => ['bank', ['account' => null, 'currency' => null], ['account' => 'required', 'currency' => 'required']],
    'cash without an account' => ['cash', ['account' => null], ['account' => 'required']],
    'cash without a currency' => ['cash', ['currency' => null], ['currency' => 'required']],
    'sales with both' => ['sales', [], ['account' => 'invalid', 'currency' => 'invalid']],
    'purchase with an account' => ['purchase', ['currency' => null], ['account' => 'invalid']],
    'general with a currency' => ['general', ['account' => null], ['currency' => 'invalid']],
    'opening with both' => ['opening', [], ['account' => 'invalid', 'currency' => 'invalid']],
    'unknown currency' => ['bank', ['currency' => 'ZZZ'], ['currency' => 'invalid']],
    'lowercase currency' => ['bank', ['currency' => 'eur'], ['currency' => 'invalid']],
    'bad code' => ['bank', ['code' => 'a b'], ['code' => 'invalid']],
]);

it('has one open journal per bank account', function (): void {
    $first = $this->journal(($this->bankJournal)());
    $second = ($this->bankJournal)(['code' => 'BNK2']);

    expect($this->refusedWith(CreateJournal::class, $second))->toBe([LedgerRefusal::ACCOUNT_HAS_JOURNAL, ['account' => LedgerRefusal::ACCOUNT_HAS_JOURNAL]]);

    $this->ask($this->bram, BlockJournal::class, ['journal' => $first->id]);
    expect($this->journal($second)->account)->toBe($this->bank->id);
});

it('makes no journal for a blocked account', function (): void {
    $this->ask($this->bram, BlockAccount::class, ['account' => $this->bank->id]);

    expect($this->refusedWith(CreateJournal::class, ($this->bankJournal)()))->toBe([LedgerRefusal::ACCOUNT_BLOCKED, ['account' => LedgerRefusal::ACCOUNT_BLOCKED]]);
});

it('makes a bank journal on a balance sheet account only', function (string $type, bool $fits): void {
    $account = $this->account(['code' => '1', 'type' => $type]);
    $input = ($this->bankJournal)(['account' => $account->id]);

    $fits
        ? expect($this->journal($input)->account)->toBe($account->id)
        : expect($this->refusedWith(CreateJournal::class, $input))->toBe([LedgerRefusal::ACCOUNT_NOT_ON_BALANCE_SHEET, ['account' => LedgerRefusal::ACCOUNT_NOT_ON_BALANCE_SHEET]]);
})->with([['asset', true], ['liability', true], ['equity', true], ['revenue', false], ['expense', false]]);

it('can give an account a journal in another currency, once the wrong one is blocked', function (): void {
    $wrong = $this->journal(($this->bankJournal)(['currency' => 'USD']));
    $this->ask($this->bram, BlockJournal::class, ['journal' => $wrong->id]);

    expect($this->journal(($this->bankJournal)(['code' => 'BNK2', 'currency' => 'EUR']))->currency)->toBe('EUR')
        ->and($this->refusedWith(UnblockJournal::class, ['journal' => $wrong->id]))->toBe([LedgerRefusal::ACCOUNT_HAS_JOURNAL, ['journal' => LedgerRefusal::ACCOUNT_HAS_JOURNAL]]);
});

it('has one open opening journal', function (): void {
    $opening = ['code' => 'BEG', 'name' => 'Beginbalans', 'type' => 'opening'];
    $first = $this->journal($opening);

    expect($this->refusedWith(CreateJournal::class, [...$opening, 'code' => 'BEG2']))->toBe([LedgerRefusal::OPENING_JOURNAL_EXISTS, ['type' => LedgerRefusal::OPENING_JOURNAL_EXISTS]]);

    $this->ask($this->bram, BlockJournal::class, ['journal' => $first->id]);
    $this->journal([...$opening, 'code' => 'BEG2']);

    expect($this->refusedWith(UnblockJournal::class, ['journal' => $first->id]))->toBe([LedgerRefusal::OPENING_JOURNAL_EXISTS, ['journal' => LedgerRefusal::OPENING_JOURNAL_EXISTS]]);
});

it('unblocks a journal, also one that is open already', function (): void {
    $journal = $this->journal(($this->bankJournal)());

    expect($this->ask($this->bram, UnblockJournal::class, ['journal' => $journal->id])->isBlocked)->toBeFalse()
        ->and($this->lastLogged()[3])->toBe(['blocked' => ['old' => false, 'new' => false]]);

    $this->ask($this->bram, BlockJournal::class, ['journal' => $journal->id]);

    expect($this->ask($this->bram, UnblockJournal::class, ['journal' => $journal->id]))->toEqual($journal)
        ->and($this->lastLogged())->toBe(['journals.unblock', 'journal', $journal->id, ['blocked' => ['old' => true, 'new' => false]]])
        ->and(DB::table('journals')->value('blocked_at'))->toBeNull();
});

it('does not unblock a journal of which the account is blocked or has another open journal', function (): void {
    $first = $this->journal(($this->bankJournal)());
    $this->ask($this->bram, BlockJournal::class, ['journal' => $first->id]);
    $this->ask($this->bram, BlockAccount::class, ['account' => $this->bank->id]);
    $refused = fn (): array => $this->refusedWith(UnblockJournal::class, ['journal' => $first->id]);

    expect($refused())->toBe([LedgerRefusal::ACCOUNT_BLOCKED, ['journal' => LedgerRefusal::ACCOUNT_BLOCKED]]);

    $this->ask($this->bram, UnblockAccount::class, ['account' => $this->bank->id]);
    $this->journal(($this->bankJournal)(['code' => 'BNK2']));

    expect($refused())->toBe([LedgerRefusal::ACCOUNT_HAS_JOURNAL, ['journal' => LedgerRefusal::ACCOUNT_HAS_JOURNAL]]);
});

it('blocks a journal once, and keeps the first moment', function (): void {
    $journal = $this->journal();
    $this->travelTo('2026-12-19 12:00:00');

    expect($this->ask($this->bram, BlockJournal::class, ['journal' => strtoupper($journal->id)])->isBlocked)->toBeTrue()
        ->and($this->lastLogged())->toBe(['journals.block', 'journal', $journal->id, ['blocked' => ['old' => false, 'new' => true]]]);

    $this->travelTo('2026-12-20 12:00:00');
    $this->ask($this->bram, BlockJournal::class, ['journal' => $journal->id]);

    expect($this->lastLogged()[3])->toBe(['blocked' => ['old' => true, 'new' => true]])
        ->and((string) DB::table('journals')->value('blocked_at'))->toStartWith('2026-12-19 12:00:00');
});

it('lets only a bookkeeper and an owner change journals (API-2)', function (): void {
    $journal = ['journal' => $this->journal()->id];

    foreach ([CreateJournal::class => ($this->bankJournal)(), BlockJournal::class => $journal, UnblockJournal::class => $journal] as $action => $input) {
        expect($this->refusal(fn () => $this->ask($this->cas, $action, $input))->refusal)->toBe(Refused::FORBIDDEN);
    }
});

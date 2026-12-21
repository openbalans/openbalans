<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Administrations\NoCurrentAdministration;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Accounts\BlockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\CreateAccount;
use Openbalans\Core\Ledger\Actions\Accounts\ListAccounts;
use Openbalans\Core\Ledger\Actions\Accounts\MapAccountToRgs;
use Openbalans\Core\Ledger\Actions\Accounts\RemoveRgsCode;
use Openbalans\Core\Ledger\Actions\Accounts\UnblockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\UpdateAccount;
use Openbalans\Core\Ledger\Actions\FiscalYears\DeleteLastFiscalYear;
use Openbalans\Core\Ledger\Actions\Journals\BlockJournal;
use Openbalans\Core\Ledger\Actions\Journals\CreateJournal;
use Openbalans\Core\Ledger\Actions\Journals\ListJournals;
use Openbalans\Core\Ledger\Actions\Journals\UnblockJournal;
use Openbalans\Core\Ledger\Actions\SetUpLedger;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\AccountRgsMapping;
use Openbalans\Core\Ledger\Models\FiscalYear;
use Openbalans\Core\Ledger\Models\Journal;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Ledger\Models\Period;
use Tests\Support\Ledger\KeepsBooks;
use Tests\Support\LedgerRows;

pest()->use(KeepsBooks::class);

// Bram may do everything in both, so only the administration keeps them apart.
beforeEach(function (): void {
    $this->setUpBooks();
    $this->bankOfB = $this->account(administration: $this->b->id);
    $this->ask($this->bram, MapAccountToRgs::class, ['account' => $this->bankOfB->id, 'version' => '3.9', 'code' => 'BLimBanRba'], administration: $this->b->id);
    $this->journalOfB = $this->journal(administration: $this->b->id);
    $this->yearOfB = $this->year('2026-01-01', '2026-12-31', $this->b->id);
    LedgerRows::draft((int) DB::table('periods')->min('id'), values: ['administration_id' => $this->b->id]);
    $this->before = $this->booksOf($this->b->id);
});

it('answers the same for a record of another administration and one that does not exist (DATA-1)', function (string $action, Closure $input): void {
    $answer = fn (string $account, string $journal, string $year): array => $this->refusedWith($action, $input($account, $journal, $year));
    $nobody = '00000000-0000-7000-8000-000000000000';

    expect($answer($this->bankOfB->id, $this->journalOfB->id, $this->yearOfB->id))->toBe($answer($nobody, $nobody, $nobody))->toBe([Refused::NOT_FOUND, []])
        ->and($this->booksOf($this->b->id))->toBe($this->before);
})->with([
    'update account' => [UpdateAccount::class, fn (string $account): array => ['account' => $account, 'code' => '1', 'name' => 'X', 'type' => 'asset', 'normalSide' => 'debit']],
    'block account' => [BlockAccount::class, fn (string $account): array => ['account' => $account]],
    'unblock account' => [UnblockAccount::class, fn (string $account): array => ['account' => $account]],
    'unblock journal' => [UnblockJournal::class, fn (string $account, string $journal): array => ['journal' => $journal]],
    'delete fiscal year' => [DeleteLastFiscalYear::class, fn (string $account, string $journal, string $year): array => ['fiscalYear' => $year]],
    'remove RGS code' => [RemoveRgsCode::class, fn (string $account): array => ['account' => $account, 'version' => '3.9']],
    'map account' => [MapAccountToRgs::class, fn (string $account): array => ['account' => $account, 'version' => '3.9', 'code' => 'BLimKasKas']],
    'journal for the account' => [CreateJournal::class, fn (string $account): array => ['code' => 'BNK', 'name' => 'Bank', 'type' => 'bank', 'account' => $account, 'currency' => 'EUR']],
    'block journal' => [BlockJournal::class, fn (string $account, string $journal): array => ['journal' => $journal]],
]);

it('lists only its own accounts and journals (DATA-1)', function (): void {
    expect($this->ask($this->bram, ListAccounts::class)->accounts)->toBe([])
        ->and($this->ask($this->bram, ListJournals::class)->journals)->toBe([]);
});

it('sets up one administration, with the same codes and dates as another, and leaves the other alone (DATA-1)', function (): void {
    $this->ask($this->bram, SetUpLedger::class, ['legalForm' => 'sole_trader', 'startsOn' => '2026-01-01', 'endsOn' => '2026-12-31']);

    expect($this->booksOf($this->b->id))->toBe($this->before)
        ->and(DB::table('administrations')->where('id', $this->b->id)->value('legal_form'))->toBeNull()
        ->and($this->refusedWith(CreateAccount::class, self::BANK)[0])->toBe('code_taken')
        ->and($this->year('2027-01-01', '2027-12-31')->label)->toBe('2027');
});

it('reads its own rows only, and none without an administration (DATA-1)', function (string $model): void {
    expect($this->in($this->a, fn (): int => $model::query()->count()))->toBe(0)
        ->and($this->in($this->b, fn (): int => $model::query()->count()))->toBeGreaterThan(0)
        ->and(fn (): int => $model::query()->count())->toThrow(NoCurrentAdministration::class);
})->with([Account::class, AccountRgsMapping::class, Journal::class, FiscalYear::class, Period::class, JournalEntry::class]);

it('cannot refer to a record of another administration, also not in SQL (DATA-1)', function (string $table, Closure $row): void {
    $insert = fn (int $administration): bool => DB::transaction(fn (): bool => DB::table($table)->insert(['administration_id' => $administration, ...$row()]));

    try {
        $insert($this->a->id);
        $this->fail('The database accepted a reference to another administration.');
    } catch (QueryException $exception) {
        expect((string) $exception->getPrevious()?->getMessage())->toMatch('/foreign key constraint/i');
    }

    // The same row in its own administration is fine, so only that was wrong.
    expect($insert($this->b->id))->toBeTrue();
})->with([
    'RGS code' => ['account_rgs_mappings', fn (): array => ['account_id' => DB::table('accounts')->value('id'), 'rgs_version' => '4.0', 'rgs_code' => 'BLimKasKas']],
    'journal' => ['journals', fn (): array => [
        'uuid' => '00000000-0000-7000-8000-000000000000', 'code' => 'X', 'name' => 'X', 'type' => 'bank', 'offset_account_id' => DB::table('accounts')->value('id'),
    ]],
    'period' => ['periods', fn (): array => ['fiscal_year_id' => DB::table('fiscal_years')->value('id'), 'number' => 99, 'starts_on' => '2030-01-01', 'ends_on' => '2030-01-31']],
]);

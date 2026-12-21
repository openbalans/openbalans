<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Ledger\Actions\Accounts\MapAccountToRgs;
use Openbalans\Core\Ledger\Actions\Accounts\RemoveRgsCode;
use Openbalans\Core\Ledger\Actions\Accounts\RgsCodeOutput;
use Openbalans\Core\Ledger\Actions\Accounts\UpdateAccount;
use Openbalans\Core\Ledger\Actions\FiscalYears\DeleteLastFiscalYear;
use Openbalans\Core\Ledger\Actions\Journals\BlockJournal;
use Openbalans\Core\Ledger\Actions\Journals\CreateJournal;
use Openbalans\Core\Ledger\Actions\Journals\UnblockJournal;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Tests\Support\Ledger\KeepsEntries;

pest()->use(KeepsEntries::class);

beforeEach(function (): void {
    $this->setUpEntries();
    $this->office = ['account' => $this->accountId('4500'), 'code' => '4500', 'name' => 'Kantoor', 'type' => 'expense', 'normalSide' => 'debit'];
});

it('fixes the code and type of an account once a final entry uses it (LED-2)', function (array $change, string $field): void {
    $this->draft();
    expect($this->ask($this->bram, UpdateAccount::class, $this->office)->name)->toBe('Kantoor');
    $this->posted();

    expect($this->refusedWith(UpdateAccount::class, [...$this->office, ...$change]))->toBe([LedgerRefusal::ACCOUNT_IN_USE, [$field => LedgerRefusal::ACCOUNT_IN_USE]])
        ->and($this->ask($this->bram, UpdateAccount::class, [...$this->office, 'name' => 'Papier', 'normalSide' => 'credit'])->name)->toBe('Papier');
})->with([[['code' => '4501'], 'code'], [['type' => 'revenue'], 'type']]);

it('leaves an account free while only a draft uses it', function (): void {
    $this->draft();

    expect($this->ask($this->bram, UpdateAccount::class, [...$this->office, 'code' => '4501', 'type' => 'revenue'])->code)->toBe('4501');
});

it('replaces the RGS code of a used account, but does not remove it (LED-2)', function (): void {
    $rgs = ['account' => $this->accountId('4500'), 'version' => '3.9'];
    $this->posted();

    expect($this->refusedWith(RemoveRgsCode::class, $rgs))->toBe([LedgerRefusal::RGS_CODE_IN_USE, ['version' => LedgerRefusal::RGS_CODE_IN_USE]])
        ->and($this->ask($this->bram, MapAccountToRgs::class, [...$rgs, 'code' => 'WBedAlkOal'])->rgsCodes)->toEqual([new RgsCodeOutput('3.9', 'WBedAlkOal')]);
});

it('does not open a journal in another currency than an earlier one with entries', function (): void {
    $dollars = ['code' => 'USD', 'name' => 'Bank USD', 'type' => 'bank', 'account' => $this->accountId('1100'), 'currency' => 'USD'];
    $block = fn (string $journal) => $this->ask($this->bram, BlockJournal::class, ['journal' => $journal]);
    $block($this->journalId('BNK'));
    $usd = $this->ask($this->bram, CreateJournal::class, $dollars);
    $block($usd->id);
    $this->draft(['journal' => $this->journalId('MEM')]);
    DB::table('journal_entries')->update(['journal_id' => DB::table('journals')->where('administration_id', $this->a->id)->where('code', 'BNK')->value('id')]);
    $refused = fn (string $field): array => [LedgerRefusal::ACCOUNT_HAS_OTHER_CURRENCY, [$field => LedgerRefusal::ACCOUNT_HAS_OTHER_CURRENCY]];

    expect($this->refusedWith(CreateJournal::class, [...$dollars, 'code' => 'USD2']))->toBe($refused('currency'))
        ->and($this->refusedWith(UnblockJournal::class, ['journal' => $usd->id]))->toBe($refused('journal'))
        ->and($this->ask($this->bram, UnblockJournal::class, ['journal' => $this->journalId('BNK')])->isBlocked)->toBeFalse();
});

it('does not delete a year with an entry, draft or final (LED-8)', function (string $how): void {
    $this->{$how}();
    $year = (string) DB::table('fiscal_years')->where('administration_id', $this->a->id)->value('uuid');

    expect($this->refusedWith(DeleteLastFiscalYear::class, ['fiscalYear' => $year]))->toBe([LedgerRefusal::FISCAL_YEAR_IN_USE, ['fiscalYear' => LedgerRefusal::FISCAL_YEAR_IN_USE]]);
})->with(['draft', 'posted']);

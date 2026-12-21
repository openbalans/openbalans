<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Ledger\Actions\Accounts\BlockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\CreateAccount;
use Openbalans\Core\Ledger\Actions\Accounts\MapAccountToRgs;
use Openbalans\Core\Ledger\Actions\Accounts\RemoveRgsCode;
use Openbalans\Core\Ledger\Actions\Accounts\UnblockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\UpdateAccount;
use Openbalans\Core\Ledger\Actions\Entries\DeleteDraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\Entries\UpdateDraftEntry;
use Openbalans\Core\Ledger\Actions\FiscalYears\CreateFiscalYear;
use Openbalans\Core\Ledger\Actions\FiscalYears\DeleteLastFiscalYear;
use Openbalans\Core\Ledger\Actions\Journals\BlockJournal;
use Openbalans\Core\Ledger\Actions\Journals\CreateJournal;
use Openbalans\Core\Ledger\Actions\Journals\UnblockJournal;
use Openbalans\Core\Ledger\Actions\SetUpLedger;
use Openbalans\Core\Models\LoggedAction;
use Tests\Support\Ledger\RunsTogether;

pest()->use(RunsTogether::class);

beforeEach(function (): void {
    $this->setUpTogether();
    $this->bank = ['code' => '1100', 'name' => 'Bank', 'type' => 'asset', 'normalSide' => 'debit'];
});

it('does one change of the books at a time', function (string $action, array $input, string $refusal, string $table, int $rows): void {
    LoggedAction::creating(fn () => $this->startOther($action, $input));
    $this->perform($action, $input);

    expect($this->answerOfOther())->toBe("waiting\n{$refusal}")
        ->and(DB::table($table)->count())->toBe($rows);
})->with([
    'same code' => [CreateAccount::class, ['code' => '1100', 'name' => 'Bank', 'type' => 'asset', 'normalSide' => 'debit'], 'code_taken', 'accounts', 1],
    'same year' => [CreateFiscalYear::class, ['startsOn' => '2026-01-01', 'endsOn' => '2026-12-31'], 'fiscal_year_does_not_connect', 'periods', 12],
    'set up twice' => [SetUpLedger::class, ['legalForm' => 'sole_trader', 'startsOn' => '2026-01-01', 'endsOn' => '2026-12-31'], 'already_set_up', 'accounts', 50],
]);

it('does not block an account that gets a journal meanwhile', function (): void {
    $account = $this->perform(CreateAccount::class, $this->bank);
    LoggedAction::creating(fn () => $this->startOther(BlockAccount::class, ['account' => $account->id]));
    $this->perform(CreateJournal::class, ['code' => 'BNK', 'name' => 'Bank', 'type' => 'bank', 'account' => $account->id, 'currency' => 'EUR']);

    expect($this->answerOfOther())->toBe("waiting\naccount_has_journal")
        ->and(DB::table('accounts')->value('blocked_at'))->toBeNull();
});

// One test, because migrating for each action takes minutes on MySQL.
it('starts every change with the lock on the administration, drafting and posting too (ADR-0008)', function (): void {
    $nobody = '00000000-0000-7000-8000-000000000000';
    $year = ['startsOn' => '2026-01-01', 'endsOn' => '2026-12-31'];
    $calls = [
        [CreateAccount::class, $this->bank, 'succeeded'],
        [UpdateAccount::class, ['account' => $nobody, ...$this->bank], 'not_found'],
        [BlockAccount::class, ['account' => $nobody], 'not_found'],
        [UnblockAccount::class, ['account' => $nobody], 'not_found'],
        [MapAccountToRgs::class, ['account' => $nobody, 'version' => '3.9', 'code' => 'BLimBanRba'], 'not_found'],
        [RemoveRgsCode::class, ['account' => $nobody, 'version' => '3.9'], 'not_found'],
        [CreateJournal::class, ['code' => 'MEM', 'name' => 'Memoriaal', 'type' => 'general'], 'succeeded'],
        [BlockJournal::class, ['journal' => $nobody], 'not_found'],
        [UnblockJournal::class, ['journal' => $nobody], 'not_found'],
        [CreateFiscalYear::class, $year, 'succeeded'],
        [DeleteLastFiscalYear::class, ['fiscalYear' => $nobody], 'not_found'],
        [SetUpLedger::class, ['legalForm' => 'sole_trader', ...$year], 'already_set_up'],
        [DraftEntry::class, ['journal' => $nobody, 'entryDate' => '2026-01-15', 'description' => 'Papier'], 'not_found'],
        [UpdateDraftEntry::class, ['entry' => $nobody, 'journal' => $nobody, 'entryDate' => '2026-01-15', 'description' => 'Papier'], 'not_found'],
        [DeleteDraftEntry::class, ['entry' => $nobody], 'not_found'],
        [PostEntry::class, ['entry' => $nobody, 'seen' => str_repeat('0', 64)], 'not_found'],
    ];

    foreach ($calls as [$action, $input, $answer]) {
        DB::transaction(function () use ($action, $input): void {
            DB::table('administrations')->where('id', $this->administration->id)->lockForNoKeyUpdate()->first();
            $this->startOther($action, $input);
        });

        expect([$action, $this->answerOfOther()])->toBe([$action, "waiting\n{$answer}"]);
    }
});

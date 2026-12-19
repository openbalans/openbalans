<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Ledger\Actions\Accounts\BlockAccount;
use Openbalans\Ledger\Actions\Accounts\CreateAccount;
use Openbalans\Ledger\Actions\Accounts\MapAccountToRgs;
use Openbalans\Ledger\Actions\Accounts\RemoveRgsCode;
use Openbalans\Ledger\Actions\Accounts\UnblockAccount;
use Openbalans\Ledger\Actions\Accounts\UpdateAccount;
use Openbalans\Ledger\Actions\FiscalYears\CreateFiscalYear;
use Openbalans\Ledger\Actions\FiscalYears\DeleteLastFiscalYear;
use Openbalans\Ledger\Actions\Journals\BlockJournal;
use Openbalans\Ledger\Actions\Journals\CreateJournal;
use Openbalans\Ledger\Actions\Journals\UnblockJournal;
use Openbalans\Ledger\Actions\SetUpLedger;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\LoggedAction;
use Symfony\Component\Process\Process;
use Tests\Support\Members\CommitsChanges;
use Tests\Support\Members\MakesMembers;

pest()->use(CommitsChanges::class, MakesMembers::class);

beforeEach(function (): void {
    $this->administration = Administration::query()->create(['name' => 'Bakkerij A']);
    $this->anna = $this->person('Anna');
    $this->enroll($this->administration, $this->anna, Role::Owner);
    $this->bank = ['code' => '1100', 'name' => 'Bank', 'type' => 'asset', 'normalSide' => 'debit'];
    $this->act = fn (string $action, array $input): mixed => app(Entrance::class)->enter(
        EntryPoint::Screen, new Requester(RequesterKind::User, (string) $this->anna->id), $this->administration->id,
        fn (): mixed => app(Runner::class)->run($action, $input),
    );

    // Call it inside a transaction: when it returns, the other process waits for that transaction.
    $this->startOther = function (string $action, array $input): void {
        $this->process = new Process([
            PHP_BINARY, base_path('tests/Support/Members/run-action.php'), $action, $this->administration->id, $this->anna->id, json_encode($input),
        ], env: $this->databaseOfProcess, timeout: 20);
        $this->process->start();
        $this->process->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'waiting'));

        // Only to catch a lock that does not hold; a lock that works always passes.
        for ($i = 0; $i < 30 && $this->process->isRunning(); $i++) {
            usleep(10_000);
        }

        $this->hasWaited = $this->process->isRunning();
    };

    $this->answer = function (): string {
        $this->process->wait();
        expect($this->hasWaited)->toBeTrue('The other process did not wait: '.$this->process->getCommandLine().$this->process->getOutput());

        return $this->process->getOutput().$this->process->getErrorOutput();
    };
});

it('does one change of the books at a time', function (string $action, array $input, string $refusal, string $table, int $rows): void {
    LoggedAction::creating(fn () => ($this->startOther)($action, $input));
    ($this->act)($action, $input);

    expect(($this->answer)())->toBe("waiting\n{$refusal}")
        ->and(DB::table($table)->count())->toBe($rows);
})->with([
    'same code' => [CreateAccount::class, ['code' => '1100', 'name' => 'Bank', 'type' => 'asset', 'normalSide' => 'debit'], 'code_taken', 'accounts', 1],
    'same year' => [CreateFiscalYear::class, ['startsOn' => '2026-01-01', 'endsOn' => '2026-12-31'], 'fiscal_year_does_not_connect', 'periods', 12],
    'set up twice' => [SetUpLedger::class, ['legalForm' => 'sole_trader', 'startsOn' => '2026-01-01', 'endsOn' => '2026-12-31'], 'already_set_up', 'accounts', 50],
]);

it('does not block an account that gets a journal meanwhile', function (): void {
    $account = ($this->act)(CreateAccount::class, $this->bank);
    LoggedAction::creating(fn () => ($this->startOther)(BlockAccount::class, ['account' => $account->id]));
    ($this->act)(CreateJournal::class, ['code' => 'BNK', 'name' => 'Bank', 'type' => 'bank', 'account' => $account->id, 'currency' => 'EUR']);

    expect(($this->answer)())->toBe("waiting\naccount_has_journal")
        ->and(DB::table('accounts')->value('blocked_at'))->toBeNull();
});

// One test, because migrating for each action takes minutes on MySQL.
it('starts every change with the lock on the administration, as drafting and posting will (ADR-0008)', function (): void {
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
    ];

    foreach ($calls as [$action, $input, $answer]) {
        DB::transaction(function () use ($action, $input): void {
            DB::table('administrations')->where('id', $this->administration->id)->lockForNoKeyUpdate()->first();
            ($this->startOther)($action, $input);
        });

        expect([$action, ($this->answer)()])->toBe([$action, "waiting\n{$answer}"]);
    }
});

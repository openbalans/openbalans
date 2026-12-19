<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Openbalans\Platform\Transaction;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

$refused = fn (): int => LedgerRows::finalize(LedgerRows::draft(LedgerRows::period(), []));

$works = function (): void {
    expect(DB::transactionLevel())->toBe(0)
        ->and(DB::connection()->getPdo()->inTransaction())->toBeFalse()
        ->and(DB::table('journal_entries')->count())->toBe(0);

    Transaction::run(fn (): int => Transaction::run(fn (): int => LedgerRows::february()));
    expect(DB::transactionLevel())->toBe(0);

    // Through a new connection, because an open transaction would see its own rows. SQLite in memory has only one.
    if (LedgerRows::driver() !== 'sqlite') {
        DB::purge();
    }
    expect(DB::table('periods')->count())->toBe(1);
};

it('reports a refusal and commits what follows', function (int $depth) use ($refused, $works): void {
    $run = array_reduce(range(1, $depth), fn (Closure $inner): Closure => fn (): mixed => Transaction::run($inner), $refused);

    expect($run)->toThrow(QueryException::class, 'LED-1:');
    $works();
})->with([1, 2, 3]);

it('also does so when Laravel itself starts a transaction inside', function () use ($refused, $works): void {
    expect(fn (): mixed => Transaction::run(fn () => DB::transaction($refused)))->toThrow(Throwable::class);
    $works();
});

it('never commits half of the work when a refusal inside is caught', function (bool $isNested) use ($refused, $works): void {
    $run = fn () => Transaction::run(function () use ($refused, $isNested): void {
        LedgerRows::february();

        try {
            $isNested ? Transaction::run($refused) : LedgerRows::period(['ends_on' => '2025-12-31']);
        } catch (QueryException $exception) {
            expect($exception->getPrevious()?->getMessage())->toContain($isNested ? 'LED-1:' : 'LED-8:');
        }
        LedgerRows::period(['starts_on' => '2026-03-01', 'ends_on' => '2026-03-31']);
    });

    if (LedgerRows::driver() === 'sqlsrv') {
        // There the refusal ended the whole transaction, so the outer one cannot succeed either.
        expect($run)->toThrow(RuntimeException::class, 'rolled back');
        $works();

        return;
    }

    // A failed statement ends the transaction on PostgreSQL too, but there every later statement fails.
    if (LedgerRows::driver() === 'pgsql' && ! $isNested) {
        expect($run)->toThrow(QueryException::class, 'current transaction is aborted');
        $works();

        return;
    }

    $run();
    expect(DB::transactionLevel())->toBe(0)->and(DB::table('periods')->count())->toBe(2);
})->with(['in its own transaction' => true, 'directly' => false]);

it('does not report success when a refusal was the last thing that happened', function () use ($works): void {
    $run = fn () => Transaction::run(function (): void {
        LedgerRows::february();
        rescue(fn (): int => LedgerRows::period(['ends_on' => '2025-12-31']), report: false);
    });

    // PostgreSQL turns the commit into a rollback without an error, SQL Server has undone everything already.
    if (in_array(LedgerRows::driver(), ['pgsql', 'sqlsrv'], true)) {
        expect($run)->toThrow(RuntimeException::class, 'rolled back');
        $works();

        return;
    }

    // The other databases undo that statement only.
    $run();
    expect(DB::table('periods')->count())->toBe(1);
});

it('still tries the outermost transaction again after a deadlock inside', function (): void {
    $tries = 0;

    Transaction::run(function () use (&$tries): void {
        LedgerRows::february();
        Transaction::run(function () use (&$tries): void {
            if (++$tries < 2) {
                throw new PDOException('deadlock detected');
            }
        });
    }, 2);

    expect($tries)->toBe(2)->and(DB::table('periods')->count())->toBe(1)->and(DB::transactionLevel())->toBe(0);
});

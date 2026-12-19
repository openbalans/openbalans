<?php

declare(strict_types=1);

namespace Openbalans\Platform;

use Closure;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Contracts\Database\LostConnectionDetector;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

/**
 * The way to run a transaction outside this package, because it gives no access to the connection (DATA-1).
 *
 * Only the outermost call tries again after a lock or deadlock. The closure can therefore run more than once:
 * it loads its own models and does nothing outside the database.
 *
 * A lost connection, a deadlock, on SQL Server a refusal by a trigger and on PostgreSQL any error undo the whole transaction.
 * Laravel does not notice when the caller catches the error, and then reports success. So this class asks the database before
 * every nested call and before the commit, and refuses both when the transaction is gone.
 *
 * It cannot stop a plain statement, or DB::transaction, after a caught error. The database may store it on its own. Only after
 * a refusal or deadlock on SQL Server it joins a new transaction, which is not committed. So let the error go up to the
 * outermost call.
 */
final class Transaction
{
    private static int $depth = 0;

    /** Laravel's transaction level during the work of the outermost call. */
    private static int $level = 0;

    /** The number that SQL Server gave the transaction. It starts a new one by itself, and only this shows that (DB-2, ADR-0002). */
    private static mixed $number = null;

    /** Why the transaction around the current call is gone. */
    private static ?Throwable $lost = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @param  int<1, max>  $attempts
     * @return T
     */
    public static function run(Closure $callback, int $attempts = 1): mixed
    {
        if (self::$depth > 0) {
            self::ensureIntact();
        }

        $level = DB::transactionLevel();
        $failure = null;

        try {
            return self::attempt($callback, $attempts, $level, $failure);
        } catch (Throwable $exception) {
            if ($failure instanceof Throwable && (DB::transactionLevel() !== $level || $exception instanceof DeadlockException)) {
                self::$lost ??= $failure;
            }

            // Only the outermost call cleans up: until then, new statements still belong to a lost transaction.
            if ($level === 0) {
                self::cleanUp();
            }

            // When the work failed, anything else is only an error from undoing it.
            throw $failure ?? $exception;
        }
    }

    /**
     * Refuses when the database no longer has the transaction of the outermost call. Also for use before writing something that
     * must never be stored without the rest, such as a log entry.
     */
    public static function ensureIntact(): void
    {
        $cause = self::$lost;

        if (! $cause instanceof Throwable && self::$depth > 0 && DB::transactionLevel() >= self::$level) {
            try {
                // After an error PostgreSQL refuses this query, and only its answer tells PDO that MySQL or MariaDB has no transaction.
                $number = DB::scalar(DB::getDriverName() === 'sqlsrv' ? 'select current_transaction_id()' : 'select null');

                if ($number === self::$number && DB::getPdo()->inTransaction()) {
                    return;
                }
            } catch (Throwable $exception) {
                $cause = $exception;
            }
        }

        throw new RuntimeException('The database has already rolled back this transaction.', previous: $cause);
    }

    /**
     * Passes on the error that a caller caught although it undid the whole transaction. Costs no query, so it fits before every
     * write: that would be stored on its own, and again when the outermost call tries again.
     */
    public static function throwHiddenLoss(): void
    {
        if (self::$depth > 0 && self::$lost instanceof Throwable) {
            throw self::$lost;
        }
    }

    /** SQLite can still have a transaction open after a failed commit, which would show its own rows. */
    private static function cleanUp(): void
    {
        try {
            DB::rollBack(0);

            // Laravel has none after a lost connection.
            $pdo = DB::getRawPdo();

            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
        } catch (Throwable $exception) {
            report($exception);
            DB::disconnect();
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @param  int<1, max>  $attempts
     * @return T
     */
    private static function attempt(Closure $callback, int $attempts, int $level, ?Throwable &$failure): mixed
    {
        return DB::transaction(function () use ($callback, $level, &$failure): mixed {
            $failure = null;
            $isOutermost = self::$depth++ === 0;

            try {
                if ($isOutermost) {
                    self::$lost = null;
                    self::$level = $level + 1;
                    self::$number = DB::getDriverName() === 'sqlsrv' ? DB::scalar('select current_transaction_id()') : null;
                }

                $result = $callback();

                // Once is enough for the nested calls too.
                if ($isOutermost) {
                    self::ensureIntact();
                }

                if (DB::transactionLevel() !== $level + 1) {
                    throw new RuntimeException('A transaction inside this one was not ended.');
                }

                return $result;
            } catch (Throwable $exception) {
                throw $failure = $exception;
            } finally {
                self::$depth--;
            }
        }, $attempts);
    }

    /** Whether the work of a transaction is running. False again while callbacks run after the commit. */
    public static function isRunning(): bool
    {
        return self::$depth > 0;
    }

    /** Whether Laravel tries again after this error. */
    public static function isLock(Throwable $exception): bool
    {
        return app(ConcurrencyErrorDetector::class)->causedByConcurrencyError($exception);
    }

    public static function isLostConnection(Throwable $exception): bool
    {
        return app(LostConnectionDetector::class)->causedByLostConnection($exception);
    }
}

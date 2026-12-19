<?php

declare(strict_types=1);

namespace Openbalans\Platform;

use Closure;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Contracts\Database\LostConnectionDetector;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The way to run a transaction outside this package, because it gives no access to the connection (DATA-1).
 *
 * Only the outermost call tries again after a lock or deadlock. The closure can therefore run more than once:
 * it loads its own models and does nothing outside the database.
 */
final class Transaction
{
    private static int $depth = 0;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @param  int<1, max>  $attempts
     * @return T
     */
    public static function run(Closure $callback, int $attempts = 1): mixed
    {
        try {
            return DB::transaction(function () use ($callback): mixed {
                self::$depth++;

                try {
                    return $callback();
                } finally {
                    self::$depth--;
                }
            }, $attempts);
        } catch (Throwable $exception) {
            self::endFailedCommit();

            throw $exception;
        }
    }

    /** After a failed commit Laravel counts no transaction, but SQLite can still have one open, which would show its own rows. */
    private static function endFailedCommit(): void
    {
        try {
            if (DB::transactionLevel() === 0 && DB::getPdo()->inTransaction()) {
                DB::getPdo()->rollBack();
            }
        } catch (Throwable $exception) {
            report($exception);
            DB::disconnect();
        }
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

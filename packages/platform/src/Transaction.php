<?php

declare(strict_types=1);

namespace Openbalans\Platform;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The way to run a transaction outside this package, because it gives no access to the connection (DATA-1).
 *
 * Only the outermost call tries again after a lock or deadlock. The closure can therefore run more than once:
 * it loads its own models and does nothing outside the database.
 */
final class Transaction
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @param  int<1, max>  $attempts
     * @return T
     */
    public static function run(Closure $callback, int $attempts = 1): mixed
    {
        return DB::transaction(fn (): mixed => $callback(), $attempts);
    }
}

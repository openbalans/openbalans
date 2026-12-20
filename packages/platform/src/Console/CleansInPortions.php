<?php

declare(strict_types=1);

namespace Openbalans\Platform\Console;

use Closure;
use Illuminate\Contracts\Database\Query\Builder;

/** Small portions, so other actions do not wait for a clean-up. */
trait CleansInPortions
{
    private const int PORTION = 1000;

    /**
     * Asks again what is expired while changing it, because a row can be used in between.
     *
     * @param  Closure(): Builder  $expired  a new query each time
     * @param  Closure(Builder): mixed  $change
     * @param  int|string  $last  comes before every id, of the same type
     */
    private function inPortions(Closure $expired, Closure $change, int|string $last = 0): int
    {
        $total = 0;

        do {
            $ids = $expired()->where('id', '>', $last)->orderBy('id')->limit(self::PORTION)->pluck('id')->all();
            $change($expired()->whereIn('id', $ids));
            $total += count($ids);
            $last = end($ids);
        } while (count($ids) === self::PORTION);

        return $total;
    }
}

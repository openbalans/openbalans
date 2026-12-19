<?php

declare(strict_types=1);

namespace Openbalans\Platform\Console;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Runs every day. The only code that may remove or change rows of the security log. */
final class CleanSecurityLog extends Command
{
    protected $signature = 'openbalans:clean-security-log';

    protected $description = 'Remove expired rows from the security log, and IP addresses and devices after a year';

    /** Small enough to not keep other actions waiting for the log. */
    private const int PORTION = 1000;

    public function handle(): int
    {
        $now = Date::now('UTC');
        $removed = $this->inPortions(
            fn (Builder $log) => $log->where('delete_after', '<=', $now),
            fn (Builder $portion) => $portion->delete(),
        );
        $this->inPortions(
            fn (Builder $log) => $log->where('occurred_at', '<=', $now->clone()->subYear())
                ->where(fn (Builder $query) => $query->whereNotNull('ip')->orWhereNotNull('device')),
            fn (Builder $portion) => $portion->update(['ip' => null, 'device' => null]),
        );
        $this->components->info("Removed {$removed} expired rows.");

        return self::SUCCESS;
    }

    /**
     * @param  Closure(Builder): mixed  $filter
     * @param  Closure(Builder): mixed  $change
     */
    private function inPortions(Closure $filter, Closure $change): int
    {
        $total = 0;
        $last = 0;

        do {
            $query = DB::table('security_log');
            $filter($query);
            $ids = $query->where('id', '>', $last)->orderBy('id')->limit(self::PORTION)->pluck('id')->all();
            $change(DB::table('security_log')->whereIn('id', $ids));
            $total += count($ids);
            $last = end($ids);
        } while (count($ids) === self::PORTION);

        return $total;
    }
}

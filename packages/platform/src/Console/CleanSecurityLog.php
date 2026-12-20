<?php

declare(strict_types=1);

namespace Openbalans\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Runs every day. The only code that may remove or change rows of the security log. */
final class CleanSecurityLog extends Command
{
    use CleansInPortions;

    protected $signature = 'openbalans:clean-security-log';

    protected $description = 'Remove expired rows from the security log, and IP addresses and devices after a year';

    public function handle(): int
    {
        $now = Date::now('UTC');
        $removed = $this->inPortions(
            fn () => DB::table('security_log')->where('delete_after', '<=', $now),
            fn (Builder $portion) => $portion->delete(),
        );
        $this->inPortions(
            fn () => DB::table('security_log')->where('occurred_at', '<=', $now->clone()->subYear())
                ->where(fn (Builder $query) => $query->whereNotNull('ip')->orWhereNotNull('device')),
            fn (Builder $portion) => $portion->update(['ip' => null, 'device' => null]),
        );
        $this->components->info("Removed {$removed} expired rows.");

        return self::SUCCESS;
    }
}

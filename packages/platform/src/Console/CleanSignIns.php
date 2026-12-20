<?php

declare(strict_types=1);

namespace Openbalans\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Models\PasskeyChallenge;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\Models\SignInBrake;

/** Runs every day. The security log keeps what has to stay. */
final class CleanSignIns extends Command
{
    use CleansInPortions;

    protected $signature = 'openbalans:clean-sign-ins';

    protected $description = 'Remove sign-ins that ended, unused passkey challenges, and the IP addresses of failures that no longer count';

    public function handle(): int
    {
        $now = Date::now();
        $delete = fn (Builder $portion): mixed => $portion->delete();
        $this->inPortions(fn () => SignIn::query()->where('expires_at', '<=', $now), $delete);
        $this->inPortions(fn () => PasskeyChallenge::query()->where('expires_at', '<=', $now), $delete);
        $this->inPortions(fn () => SignInBrake::query()->where('expires_at', '<=', $now), $delete, '');

        return self::SUCCESS;
    }
}

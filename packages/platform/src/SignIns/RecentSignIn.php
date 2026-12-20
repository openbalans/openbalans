<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\Runner\FreshSignIn;

/** For five minutes after signing in or confirming, and only in that sign-in (SEC-3). */
final readonly class RecentSignIn implements FreshSignIn
{
    private const int MINUTES = 5;

    public function __construct(private Visitor $visitor) {}

    public function isFresh(Requester $requester): bool
    {
        $user = $requester->user();

        return $user !== null && SignIn::active()
            ->whereKey($this->visitor->signIn() ?? 0)
            ->where('user_id', $user)
            ->where('confirmed_at', '>', Date::now()->subMinutes(self::MINUTES))
            ->exists();
    }
}

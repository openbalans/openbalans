<?php

declare(strict_types=1);

namespace Openbalans\Platform\Runner;

use Openbalans\Platform\Actions\Requester;

/** Until signing in exists. */
final class NoFreshSignIn implements FreshSignIn
{
    public function isFresh(Requester $requester): bool
    {
        return false;
    }
}

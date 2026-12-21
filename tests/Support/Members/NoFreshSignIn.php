<?php

declare(strict_types=1);

namespace Tests\Support\Members;

use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Runner\FreshSignIn;

/** Nobody has just proven who they are. */
final class NoFreshSignIn implements FreshSignIn
{
    public function isFresh(Requester $requester): bool
    {
        return false;
    }
}

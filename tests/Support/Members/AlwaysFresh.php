<?php

declare(strict_types=1);

namespace Tests\Support\Members;

use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Runner\FreshSignIn;

/** In tests only: everybody has just proven who they are. */
final class AlwaysFresh implements FreshSignIn
{
    public function isFresh(Requester $requester): bool
    {
        return true;
    }
}

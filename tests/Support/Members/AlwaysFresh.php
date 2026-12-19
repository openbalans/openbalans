<?php

declare(strict_types=1);

namespace Tests\Support\Members;

use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Runner\FreshSignIn;

/** In tests only: everybody has just proven who they are. */
final class AlwaysFresh implements FreshSignIn
{
    public function isFresh(Requester $requester): bool
    {
        return true;
    }
}

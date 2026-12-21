<?php

declare(strict_types=1);

namespace Openbalans\Core\Runner;

use Openbalans\Core\Actions\Requester;

/** Whether the requester has just proven again who they are (SEC-3). */
interface FreshSignIn
{
    public function isFresh(Requester $requester): bool;
}

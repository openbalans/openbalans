<?php

declare(strict_types=1);

namespace Openbalans\Platform\Runner;

use Openbalans\Contracts\Actions\Permission;
use Openbalans\Platform\Actions\Requester;

/** What the runner asks before every action (API-2, SEC-5). */
interface Permissions
{
    /** For AI, both the AI itself and the person behind it have to be allowed. */
    public function allows(Requester $requester, int $administration, Permission $permission): bool;
}

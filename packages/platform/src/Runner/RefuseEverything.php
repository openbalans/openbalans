<?php

declare(strict_types=1);

namespace Openbalans\Platform\Runner;

use Openbalans\Contracts\Actions\Permission;
use Openbalans\Platform\Actions\Requester;

/** Until roles and users exist. */
final class RefuseEverything implements Permissions
{
    public function allows(Requester $requester, int $administration, Permission $permission): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Extensions;

use Openbalans\Core\Contracts\Actions\Permission;

/** What an extension may do, from a fixed list. The first four are the permissions per administration (API-2). */
enum Capability: string
{
    case Read = 'read';
    case Propose = 'propose';
    case Post = 'post';
    case Manage = 'manage';

    /** It sends or fetches data over the internet. Declared, but not yet enforced: that comes with SEC-10. */
    case Internet = 'internet';

    public static function of(Permission $permission): self
    {
        return self::from($permission->value);
    }
}

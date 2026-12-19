<?php

declare(strict_types=1);

namespace Tests\Support\Installation;

use Illuminate\Contracts\Foundation\Application;
use Openbalans\Platform\Installation\InstallationPermissions;
use Openbalans\Platform\Installation\InstallationRights;

final class GuestActions
{
    /** @param  list<string>  $names */
    public static function allow(Application $app, array $names): void
    {
        $app->bind(InstallationPermissions::class, fn (): InstallationPermissions => new InstallationPermissions($app->make(InstallationRights::class), guest: $names));
    }
}

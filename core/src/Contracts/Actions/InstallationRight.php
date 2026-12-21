<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

/** Separate from the roles: neither gives any permission in an administration. */
enum InstallationRight: string
{
    case CreateAdministrations = 'create_administrations';
    case ManageInstallation = 'manage_installation';
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Installation;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Installation\Settings;

/** @implements Action<NoInput, SettingList> */
#[Operation('installation.view_settings', Permission::Read, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final readonly class ViewSettings implements Action
{
    public function __construct(private Settings $settings) {}

    protected function handle(NoInput $input, Changes $changes): SettingList
    {
        $changes->of('installation', 1);

        return new SettingList($this->settings->all());
    }
}

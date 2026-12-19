<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Installation;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\Installation\Settings;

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

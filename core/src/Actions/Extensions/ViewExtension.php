<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Extensions\Extensions;
use Openbalans\Core\Extensions\Installed;

/** @implements Action<ExtensionInput, ExtensionDetails> */
#[Operation('extensions.view', Permission::Read, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final readonly class ViewExtension implements Action
{
    public function __construct(private Extensions $extensions) {}

    protected function handle(ExtensionInput $input, Changes $changes): ExtensionDetails
    {
        $details = $this->extensions->describe($input->package) ?? throw new Refused(Refused::NOT_FOUND);
        $changes->of('extension', Installed::idOf($details->package));

        return $details;
    }
}

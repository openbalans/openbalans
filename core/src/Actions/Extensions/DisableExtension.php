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

/**
 * From the next action on, in every process, also when it is no longer installed. Its data and tables stay.
 *
 * @implements Action<ExtensionInput, ExtensionDetails>
 */
#[Operation(
    'extensions.disable', Permission::Manage, needsFreshSignIn: true, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation,
)]
final readonly class DisableExtension implements Action
{
    public function __construct(private Extensions $extensions) {}

    protected function handle(ExtensionInput $input, Changes $changes): ExtensionDetails
    {
        $this->extensions->describe($input->package) ?? throw new Refused(Refused::NOT_FOUND);
        $changes->of('extension', Installed::idOf($input->package));
        $before = $this->extensions->disable($input->package);
        $this->extensions->record($changes, $before, null);

        return $this->extensions->describe($input->package) ?? $this->extensions->forgotten($input->package, $before->version ?? '');
    }
}

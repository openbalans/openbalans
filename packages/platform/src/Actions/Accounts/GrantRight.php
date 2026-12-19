<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Accounts;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Installation\InstallationRights;

/** @implements Action<RightInput, RightOutput> */
#[Operation(
    'accounts.grant_right', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
    scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation,
)]
final readonly class GrantRight implements Action
{
    public function __construct(private InstallationRights $rights) {}

    protected function handle(RightInput $input, Changes $changes): RightOutput
    {
        $hadRight = $this->rights->set($input->user, $input->right, true);
        $changes->of('user', $input->user)->changed($input->right->value, $hadRight, true);

        return $this->rights->describe($input->user);
    }
}

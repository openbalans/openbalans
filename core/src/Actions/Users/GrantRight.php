<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Installation\InstallationRights;

/** @implements Action<RightInput, RightOutput> */
#[Operation(
    'users.grant_right', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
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

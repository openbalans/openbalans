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
use Openbalans\Core\Invitations\Invitations;

/** @implements Action<RightInput, RightOutput> */
#[Operation(
    'users.revoke_right', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
    scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation,
)]
final readonly class RevokeRight implements Action
{
    public function __construct(private InstallationRights $rights, private Invitations $invitations) {}

    protected function handle(RightInput $input, Changes $changes): RightOutput
    {
        $changes->of('user', $input->user);
        $hadRight = $this->rights->set($input->user, $input->right, false);
        $changes->changed($input->right->value, $hadRight, false);
        $this->invitations->withdrawOfRight($input->right, $input->user, $changes);

        return $this->rights->describe($input->user);
    }
}

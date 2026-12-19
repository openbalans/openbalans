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
use Openbalans\Platform\Invitations\Invitations;

/** @implements Action<RightInput, RightOutput> */
#[Operation(
    'accounts.revoke_right', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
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

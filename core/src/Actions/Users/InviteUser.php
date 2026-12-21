<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Invitations\InvitationOutput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\Invitations;

/**
 * Gives the same answer whether the address has an account or not.
 *
 * @implements Action<InviteUserInput, InvitationOutput>
 */
#[Operation(
    'users.invite', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
    scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation,
)]
final readonly class InviteUser implements Action
{
    public function __construct(private Invitations $invitations) {}

    protected function handle(InviteUserInput $input, Changes $changes): InvitationOutput
    {
        $output = $this->invitations->forUser($input->email, array_keys(array_filter([
            InstallationRight::CreateAdministrations->value => $input->createAdministrations,
            InstallationRight::ManageInstallation->value => $input->manageInstallation,
        ])));
        $changes->of('invitation', $output->invitation)
            ->changed(InstallationRight::CreateAdministrations->value, null, $input->createAdministrations)
            ->changed(InstallationRight::ManageInstallation->value, null, $input->manageInstallation)
            ->changed('expires_at', null, $output->expiresAt);

        return $output;
    }
}

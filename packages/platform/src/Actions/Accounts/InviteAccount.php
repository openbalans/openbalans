<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Accounts;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Invitations\InvitationOutput;
use Openbalans\Platform\Invitations\Invitations;

/**
 * Gives the same answer whether the address has an account or not.
 *
 * @implements Action<InviteAccountInput, InvitationOutput>
 */
#[Operation(
    'accounts.invite', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
    scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation,
)]
final readonly class InviteAccount implements Action
{
    public function __construct(private Invitations $invitations) {}

    protected function handle(InviteAccountInput $input, Changes $changes): InvitationOutput
    {
        $output = $this->invitations->forAccount($input->email, array_keys(array_filter([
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

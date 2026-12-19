<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Accounts;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Invitations\WithdrawInvitationInput;
use Openbalans\Platform\Actions\Invitations\WithdrawnInvitation;
use Openbalans\Platform\Invitations\Invitations;

/** @implements Action<WithdrawInvitationInput, WithdrawnInvitation> */
#[Operation(
    'accounts.withdraw_invitation', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
    scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation,
)]
final readonly class WithdrawAccountInvitation implements Action
{
    public function __construct(private Invitations $invitations) {}

    protected function handle(WithdrawInvitationInput $input, Changes $changes): WithdrawnInvitation
    {
        $invitation = $this->invitations->withdrawForAccount($input->invitation);
        $changes->of('invitation', $invitation->id)->changed('expires_at', $invitation->expires_at->toIso8601ZuluString(), null);

        return new WithdrawnInvitation($invitation->id);
    }
}

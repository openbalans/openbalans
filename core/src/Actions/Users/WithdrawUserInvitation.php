<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Invitations\WithdrawInvitationInput;
use Openbalans\Core\Actions\Invitations\WithdrawnInvitation;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\Invitations;

/** @implements Action<WithdrawInvitationInput, WithdrawnInvitation> */
#[Operation(
    'users.withdraw_invitation', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
    scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation,
)]
final readonly class WithdrawUserInvitation implements Action
{
    public function __construct(private Invitations $invitations) {}

    protected function handle(WithdrawInvitationInput $input, Changes $changes): WithdrawnInvitation
    {
        $invitation = $this->invitations->withdrawForUser($input->invitation);
        $changes->of('invitation', $invitation->id)->changed('expires_at', $invitation->expires_at->toIso8601ZuluString(), null);

        return new WithdrawnInvitation($invitation->id);
    }
}

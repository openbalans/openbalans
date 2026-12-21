<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Actions\Invitations\WithdrawInvitationInput;
use Openbalans\Core\Actions\Invitations\WithdrawnInvitation;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\CurrentUser;

/** @implements Action<WithdrawInvitationInput, WithdrawnInvitation> */
#[Operation(
    'administrations.withdraw_invitation', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
    scope: Scope::Installation, installationRight: InstallationRight::CreateAdministrations,
)]
final readonly class WithdrawOwnerInvitation implements Action
{
    public function __construct(private Invitations $invitations, private CurrentUser $user) {}

    protected function handle(WithdrawInvitationInput $input, Changes $changes): WithdrawnInvitation
    {
        $invitation = $this->invitations->withdrawForFirstOwner($input->invitation, $this->user->id());
        $changes->of('invitation', $invitation->id)->changed('expires_at', $invitation->expires_at->toIso8601ZuluString(), null);

        return new WithdrawnInvitation($invitation->id);
    }
}

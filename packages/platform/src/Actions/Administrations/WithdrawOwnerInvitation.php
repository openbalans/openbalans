<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Invitations\WithdrawInvitationInput;
use Openbalans\Platform\Actions\Invitations\WithdrawnInvitation;
use Openbalans\Platform\Invitations\Invitations;
use Openbalans\Platform\Members\CurrentUser;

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

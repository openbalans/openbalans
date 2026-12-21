<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Actions\Invitations\WithdrawInvitationInput;
use Openbalans\Core\Actions\Invitations\WithdrawnInvitation;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\Members;

/** @implements Action<WithdrawInvitationInput, WithdrawnInvitation> */
#[Operation('members.withdraw_invitation', Permission::Manage, needsConfirmation: true, needsOwner: true, needsFreshSignIn: true)]
final readonly class WithdrawInvitation implements Action
{
    public function __construct(private Members $members, private Invitations $invitations) {}

    protected function handle(WithdrawInvitationInput $input, Changes $changes): WithdrawnInvitation
    {
        $invitation = $this->invitations->withdraw($this->members->administration(), $input->invitation);
        $changes->of('invitation', $invitation->id)->changed('role', $invitation->role?->value, null);

        return new WithdrawnInvitation($invitation->id);
    }
}

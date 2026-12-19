<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Platform\Actions\Invitations\WithdrawInvitationInput;
use Openbalans\Platform\Actions\Invitations\WithdrawnInvitation;
use Openbalans\Platform\Invitations\Invitations;
use Openbalans\Platform\Members\Members;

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

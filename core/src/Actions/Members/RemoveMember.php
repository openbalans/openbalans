<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\Members;

/**
 * Ends the membership. The user and the log stay.
 *
 * @implements Action<MemberInput, MemberOutput>
 */
#[Operation('members.remove', Permission::Manage, needsConfirmation: true, needsOwner: true, needsFreshSignIn: true)]
final readonly class RemoveMember implements Action
{
    public function __construct(private Members $members, private Invitations $invitations) {}

    protected function handle(MemberInput $input, Changes $changes): MemberOutput
    {
        $membership = $this->members->change($input->user);
        $changes->of('user', $membership->user_id)->changed('role', $membership->role->value, null);
        $this->members->refuseLastOwner($membership);
        $this->invitations->withdrawOfOwner($membership->administration_id, $membership->user_id, $changes);
        $membership->delete();

        return $this->members->describe($membership);
    }
}

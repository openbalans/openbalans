<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\Access;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\Members\Members;
use Openbalans\Core\Models\Membership;

/**
 * Outside the administration, so somebody who may no longer open it can still leave.
 *
 * @implements Action<LeaveInput, MemberOutput>
 */
#[Operation('members.leave', Permission::Manage, needsConfirmation: true, scope: Scope::Account)]
final readonly class LeaveAdministration implements Action
{
    public function __construct(private Access $access, private Members $members, private CurrentUser $user, private Invitations $invitations) {}

    protected function handle(LeaveInput $input, Changes $changes): MemberOutput
    {
        $user = $this->user->id();

        // Looks before it locks, so a stranger never makes the members of an administration wait.
        if (! $this->access->find($input->administration, $user) instanceof Membership) {
            throw new Refused(Refused::NOT_FOUND);
        }

        $membership = $this->access->lock($input->administration, $user) ?? throw new Refused(Refused::NOT_FOUND);
        $changes->of('user', $user)->changed('administration', $input->administration, null)->changed('role', $membership->role->value, null);
        $this->members->refuseLastOwner($membership);
        $this->invitations->withdrawOfOwner($input->administration, $user, $changes);
        $this->access->remove($input->administration, $user);

        return $this->members->describe($membership);
    }
}

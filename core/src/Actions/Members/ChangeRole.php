<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\Members\Members;

/** @implements Action<ChangeRoleInput, MemberOutput> */
#[Operation('members.change_role', Permission::Manage, needsConfirmation: true, needsOwner: true, needsFreshSignIn: true)]
final readonly class ChangeRole implements Action
{
    public function __construct(private Members $members, private CurrentUser $user, private Invitations $invitations) {}

    protected function handle(ChangeRoleInput $input, Changes $changes): MemberOutput
    {
        $membership = $this->members->change($input->user);
        $changes->of('user', $membership->user_id)->changed('role', $membership->role->value, $input->role->value);

        $brokenRule = Members::brokenRule($input->role, $membership->purpose, $membership->expires_at !== null);

        if ($brokenRule !== null) {
            throw new Refused($brokenRule);
        }

        if ($input->role !== Role::Owner) {
            $this->members->refuseLastOwner($membership);
            $this->invitations->withdrawOfOwner($membership->administration_id, $membership->user_id, $changes);
        }

        $membership->update(['role' => $input->role, 'granted_by' => $this->user->find()]);

        return $this->members->describe($membership);
    }
}

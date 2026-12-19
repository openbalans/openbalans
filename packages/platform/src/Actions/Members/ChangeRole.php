<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Members\Members;

/** @implements Action<ChangeRoleInput, MemberOutput> */
#[Operation('members.change_role', Permission::Manage, needsConfirmation: true, needsOwner: true, needsFreshSignIn: true)]
final readonly class ChangeRole implements Action
{
    public function __construct(private Members $members) {}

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
        }

        $membership->update(['role' => $input->role]);

        return $this->members->describe($membership);
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Platform\Members\Members;

/**
 * Gives a suspended member the same role again. An end date stays.
 *
 * @implements Action<MemberInput, MemberOutput>
 */
#[Operation('members.resume', Permission::Manage, needsConfirmation: true, needsOwner: true, needsFreshSignIn: true)]
final readonly class ResumeMember implements Action
{
    public function __construct(private Members $members) {}

    protected function handle(MemberInput $input, Changes $changes): MemberOutput
    {
        $membership = $this->members->change($input->user);
        $changes->of('user', $membership->user_id)->changed('suspended', $membership->suspended_at !== null, false);
        $membership->update(['suspended_at' => null, 'suspended_by_recovery' => false]);

        return $this->members->describe($membership);
    }
}

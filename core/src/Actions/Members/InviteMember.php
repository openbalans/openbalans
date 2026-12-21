<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Actions\Invitations\InvitationOutput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\Members;

/**
 * Gives the same answer whether the address has an account or not. The link tells it, to whoever has that (ADR-0012).
 *
 * @implements Action<InviteMemberInput, InvitationOutput>
 */
#[Operation('members.invite', Permission::Manage, needsConfirmation: true, needsOwner: true, needsFreshSignIn: true)]
final readonly class InviteMember implements Action
{
    public function __construct(private Members $members, private Invitations $invitations) {}

    protected function handle(InviteMemberInput $input, Changes $changes): InvitationOutput
    {
        $output = $this->invitations->forMember($this->members->administration(), $input->role, $input->email);
        $changes->of('invitation', $output->invitation)->changed('role', null, $input->role->value)->changed('expires_at', null, $output->expiresAt);

        return $output;
    }
}

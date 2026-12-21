<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\InvitationLinks;
use Openbalans\Core\Invitations\LinkTries;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\Models\Installation;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\SignIns;

/**
 * For somebody who has an account and signed in with the address that was invited.
 *
 * @implements Action<LinkInput, AcceptedInvitation>
 */
#[Operation('invitations.accept', Permission::Manage, scope: Scope::Account)]
final readonly class AcceptInvitation implements Action
{
    public function __construct(private LinkTries $tries, private InvitationLinks $links, private CurrentUser $user, private SignIns $signIns) {}

    protected function handle(LinkInput $input, Changes $changes): AcceptedInvitation
    {
        $user = User::query()->findOrFail($this->user->id());
        $result = $this->tries->run($input->token, $changes, function () use ($input, $user, $changes): AcceptedInvitation {
            // Recovery and blocking hold this lock while they end sign-ins, so from here on the answer is final.
            Installation::lock();

            if (! $this->signIns->isCurrentActive()) {
                throw new Refused(Refused::FORBIDDEN);
            }

            $invitation = $this->links->consume($input->token, $user->email);
            $changes->of('user', $user->id)->changed('invitation', null, $invitation->id);

            return new AcceptedInvitation($this->links->give($invitation, $user->id, $changes), null);
        });

        return $result instanceof LinkFailure ? new AcceptedInvitation(null, $result) : $result;
    }
}

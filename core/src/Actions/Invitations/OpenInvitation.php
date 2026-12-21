<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\InvitationLinks;
use Openbalans\Core\Invitations\LinkTries;

/**
 * Shows a guest, or somebody who signed in, what a link gives. Uses nothing up, because mail scanners open links too.
 *
 * @implements Action<LinkInput, OpenedInvitation>
 */
#[Operation('invitations.open', Permission::Manage, scope: Scope::Account)]
final readonly class OpenInvitation implements Action
{
    public function __construct(private LinkTries $tries, private InvitationLinks $links) {}

    protected function handle(LinkInput $input, Changes $changes): OpenedInvitation
    {
        $result = $this->tries->run($input->token, $changes, function () use ($input, $changes): InvitationDetails {
            $invitation = $this->links->open($input->token);
            $details = $this->links->describe($invitation);
            $this->tries->opened($invitation->id, $this->links->markOpened($invitation), $changes);

            return $details;
        });

        return $result instanceof LinkFailure ? new OpenedInvitation(null, $result) : new OpenedInvitation($result, null);
    }
}

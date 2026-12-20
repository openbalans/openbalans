<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Invitations\LinkInput;
use Openbalans\Platform\Invitations\InvitationLinks;
use Openbalans\Platform\Invitations\LinkTries;
use Openbalans\Platform\Invitations\RecoveryLinks;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\Proofs;

/**
 * Shows a guest whose account a link recovers. Uses nothing up.
 *
 * @implements Action<LinkInput, OpenedRecovery>
 */
#[Operation('users.open_recovery', Permission::Manage, scope: Scope::Installation)]
final readonly class OpenRecovery implements Action
{
    public function __construct(private LinkTries $tries, private RecoveryLinks $links, private InvitationLinks $invitations, private Proofs $proofs) {}

    protected function handle(LinkInput $input, Changes $changes): OpenedRecovery
    {
        $result = $this->tries->run($input->token, $changes, function () use ($input, $changes): RecoveryDetails {
            $link = $this->links->open($input->token);
            $person = User::query()->findOrFail($link->user_id);
            $details = new RecoveryDetails($person->email, $this->proofs->kinds($person));
            $this->tries->opened($link->id, $this->invitations->markOpened($link), $changes);

            return $details;
        });

        return $result instanceof LinkFailure ? new OpenedRecovery(null, $result) : new OpenedRecovery($result, null);
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Invitations\LinkFailure;
use Openbalans\Core\Actions\Invitations\LinkInput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\InvitationLinks;
use Openbalans\Core\Invitations\LinkTries;
use Openbalans\Core\Invitations\RecoveryLinks;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\Proofs;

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

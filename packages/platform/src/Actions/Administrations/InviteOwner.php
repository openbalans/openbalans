<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Invitations\InvitationOutput;
use Openbalans\Platform\Invitations\Invitations;
use Openbalans\Platform\Members\CurrentUser;

/**
 * Another link for the first owner, from whoever made the administration. The earlier one stops working.
 *
 * @implements Action<OwnerInput, InvitationOutput>
 */
#[Operation(
    'administrations.invite_owner', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
    scope: Scope::Installation, installationRight: InstallationRight::CreateAdministrations,
)]
final readonly class InviteOwner implements Action
{
    public function __construct(private Invitations $invitations, private CurrentUser $user) {}

    protected function handle(OwnerInput $input, Changes $changes): InvitationOutput
    {
        if (! $this->invitations->canInviteFirstOwner($input->administration, $this->user->id())) {
            throw new Refused(Refused::NOT_FOUND);
        }

        $output = $this->invitations->forFirstOwner($input->administration, $input->email);
        $changes->of('administration', $input->administration)->changed('invitation', null, $output->invitation)->changed('expires_at', null, $output->expiresAt);

        return $output;
    }
}

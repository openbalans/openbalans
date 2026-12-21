<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Administrations\NewAdministration;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\Invitations;

/**
 * Together with the invitation for its first owner. Whoever asks gets no access.
 *
 * @implements Action<CreateForOwnerInput, CreatedAdministration>
 */
#[Operation(
    'administrations.create_for_owner', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true,
    scope: Scope::Installation, installationRight: InstallationRight::CreateAdministrations,
)]
final readonly class CreateForOwner implements Action
{
    public function __construct(private NewAdministration $new, private Invitations $invitations) {}

    protected function handle(CreateForOwnerInput $input, Changes $changes): CreatedAdministration
    {
        $administration = $this->new->create($input->name, $input->currency, $changes);
        $invitation = $this->invitations->forFirstOwner($administration->id, $input->ownerEmail, 'ownerEmail');
        $changes->changed('invitation', null, $invitation->invitation)->changed('expires_at', null, $invitation->expiresAt);

        return new CreatedAdministration($administration->id, $invitation->invitation, $invitation->token, $invitation->expiresAt);
    }
}

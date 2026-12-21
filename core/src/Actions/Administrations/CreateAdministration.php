<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Administrations\NewAdministration;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\Access;
use Openbalans\Core\Members\CurrentUser;

/**
 * Whoever asks becomes the owner. CreateForOwner makes one for another.
 *
 * @implements Action<CreateAdministrationInput, AdministrationOutput>
 */
#[Operation('administrations.create', Permission::Manage, scope: Scope::Installation, installationRight: InstallationRight::CreateAdministrations)]
final readonly class CreateAdministration implements Action
{
    public function __construct(private NewAdministration $new, private Access $access, private CurrentUser $user) {}

    protected function handle(CreateAdministrationInput $input, Changes $changes): AdministrationOutput
    {
        $administration = $this->new->create($input->name, $input->currency, $changes);
        $owner = $this->user->id();
        $this->access->add($administration->id, $owner, Role::Owner, $owner);
        $changes->changed('owner', null, $owner);

        return new AdministrationOutput($administration->id, $administration->name);
    }
}

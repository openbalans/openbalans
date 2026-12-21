<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Actions\Installation\InstallationRefusal;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\Access;
use Openbalans\Core\Members\Members;
use Openbalans\Core\Models\Administration;

/**
 * For an administration whose owner cannot be reached. Earlier owners stay, because the new one can remove them.
 * Without an installation right, so only the system can run it.
 *
 * @implements Action<AssignOwnerInput, AdministrationOutput>
 */
#[Operation('administrations.assign_owner', Permission::Manage, needsReason: true, scope: Scope::Installation)]
final readonly class AssignOwner implements Action
{
    public function __construct(private Access $access, private Members $members, private Invitations $invitations) {}

    protected function handle(AssignOwnerInput $input, Changes $changes): AdministrationOutput
    {
        $administration = Administration::query()->findOrFail($input->administration);
        $user = $this->members->account($input->email);
        $changes->of('administration', $administration->id);

        if ($user->id !== $input->user) {
            throw new Refused(InstallationRefusal::OTHER_USER);
        }

        $this->access->lock($administration->id, $user->id);
        $owners = $this->access->owners($administration->id);
        $before = array_map(fn (int $owner, bool $isActive): string => $isActive ? (string) $owner : "{$owner} (suspended)", array_keys($owners), $owners);
        $changes->changed('owner', implode(',', $before) ?: null, (string) $user->id);
        $this->access->makeOwner($administration->id, $user->id);
        $this->invitations->withdrawOfAdministration($administration->id, $changes);

        return new AdministrationOutput($administration->id, $administration->name);
    }
}

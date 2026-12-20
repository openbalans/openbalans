<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Illuminate\Support\Facades\Date;
use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Installation\InstallationRights;
use Openbalans\Platform\Invitations\Invitations;
use Openbalans\Platform\Models\Installation;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\SignIns;

/**
 * Ends all their sign-ins and links at once (SEC-5). Their places and rights stay, but are of no use.
 *
 * @implements Action<UserInput, BlockedUser>
 */
#[Operation('users.block', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final readonly class BlockUser implements Action
{
    public function __construct(private InstallationRights $rights, private Invitations $invitations, private SignIns $signIns) {}

    protected function handle(UserInput $input, Changes $changes): BlockedUser
    {
        Installation::lock();
        $changes->of('user', User::query()->findOrFail($input->user)->id);

        if ($this->rights->holds($input->user, InstallationRight::ManageInstallation, isFinal: true)) {
            $this->rights->refuseLastAdministrator($input->user);
        }

        $this->invitations->withdrawOfUser($input->user, $changes);
        $user = User::query()->lockForNoKeyUpdate()->findOrFail($input->user);
        $changes->changed('blocked', $user->blocked_at !== null, true);
        $user->forceFill(['blocked_at' => $user->blocked_at ?? Date::now()])->save();
        $this->signIns->revokeAll($user->id);

        return new BlockedUser($user->id, true);
    }
}

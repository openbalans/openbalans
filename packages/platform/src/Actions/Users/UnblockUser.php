<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Invitations\Invitations;
use Openbalans\Platform\Models\User;

/**
 * Lets somebody sign in again. The sign-ins and links that blocking ended stay ended.
 *
 * @implements Action<UserInput, BlockedUser>
 */
#[Operation('users.unblock', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final readonly class UnblockUser implements Action
{
    public function __construct(private Invitations $invitations) {}

    protected function handle(UserInput $input, Changes $changes): BlockedUser
    {
        $changes->of('user', $input->user);

        // One made at the moment of blocking was not there yet to withdraw. The permission locked the installation, so nobody blocks now.
        if (User::query()->findOrFail($input->user)->blocked_at !== null) {
            $this->invitations->withdrawOfUser($input->user, $changes);
        }

        $user = User::query()->lockForNoKeyUpdate()->findOrFail($input->user);
        $changes->changed('blocked', $user->blocked_at !== null, false);
        $user->forceFill(['blocked_at' => null])->save();

        return new BlockedUser($user->id, false);
    }
}

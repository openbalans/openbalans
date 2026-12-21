<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Installation\InstallationRefusal;
use Openbalans\Core\Actions\Invitations\InvitationOutput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\CurrentUser;

/**
 * For somebody who cannot sign in any more. Whoever makes it never sees or chooses a password (ASVS 6.4.6).
 *
 * @implements Action<UserInput, InvitationOutput>
 */
#[Operation('users.create_recovery_link', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final readonly class CreateRecoveryLink implements Action
{
    public function __construct(private Invitations $invitations, private CurrentUser $current) {}

    protected function handle(UserInput $input, Changes $changes): InvitationOutput
    {
        if ($input->user === $this->current->id()) {
            throw new Refused(InstallationRefusal::OWN_ACCOUNT);
        }

        $output = $this->invitations->forRecovery($input->user);
        $changes->of('user', $input->user)->changed('recovery_link', null, $output->invitation)->changed('expires_at', null, $output->expiresAt);

        return $output;
    }
}

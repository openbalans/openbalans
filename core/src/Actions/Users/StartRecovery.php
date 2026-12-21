<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Installation\InstallationRefusal;
use Openbalans\Core\Actions\Invitations\InvitationOutput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\Members;

/**
 * The same as CreateRecoveryLink from the server, also for the only administrator. Without an installation right, so only the system can run it.
 *
 * @implements Action<StartRecoveryInput, InvitationOutput>
 */
#[Operation('users.start_recovery', Permission::Manage, needsReason: true, scope: Scope::Installation)]
final readonly class StartRecovery implements Action
{
    public function __construct(private Members $members, private Invitations $invitations) {}

    protected function handle(StartRecoveryInput $input, Changes $changes): InvitationOutput
    {
        $user = $this->members->account($input->email);
        $changes->of('user', $user->id);

        if ($user->id !== $input->user) {
            throw new Refused(InstallationRefusal::OTHER_USER);
        }

        $output = $this->invitations->forRecovery($user->id);
        $changes->changed('recovery_link', null, $output->invitation)->changed('expires_at', null, $output->expiresAt);

        return $output;
    }
}

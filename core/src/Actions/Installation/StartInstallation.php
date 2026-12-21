<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Installation;

use Openbalans\Core\Actions\Invitations\InvitationOutput;
use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Installation\InstallationRights;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Models\Installation;

/**
 * Makes the link for the first administrator. Without an installation right, so only the system can run it.
 *
 * @implements Action<NoInput, InvitationOutput>
 */
#[Operation('installation.start', Permission::Manage, scope: Scope::Installation)]
final readonly class StartInstallation implements Action
{
    public function __construct(private Invitations $invitations, private InstallationRights $rights) {}

    protected function handle(NoInput $input, Changes $changes): InvitationOutput
    {
        Installation::lock();

        if ($this->rights->hasAdministrator(isFinal: true)) {
            throw new Refused(InstallationRefusal::HAS_ADMINISTRATOR);
        }

        $output = $this->invitations->forFirstAdministrator();
        $changes->of('invitation', $output->invitation)->changed('expires_at', null, $output->expiresAt);

        return $output;
    }
}

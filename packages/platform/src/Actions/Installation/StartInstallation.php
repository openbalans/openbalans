<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Installation;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Invitations\InvitationOutput;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\Installation\InstallationRights;
use Openbalans\Platform\Invitations\Invitations;
use Openbalans\Platform\Models\Installation;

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

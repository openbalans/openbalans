<?php

declare(strict_types=1);

// Actions that do what a test asks. Their namespace is that of the core, because only the core works outside an administration.

namespace Openbalans\Core\Actions\Probes;

use Closure;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Invitations\InvitationLinks;
use Tests\Support\Actions\NoteInput;
use Tests\Support\Actions\NoteOutput;

trait DoesWhatATestAsks
{
    public function __construct(private readonly Runner $runner) {}

    protected function handle(NoteInput $input, Changes $changes): NoteOutput
    {
        $work = app('probe');
        assert($work instanceof Closure);
        $work($changes, $this->runner, $input);

        return new NoteOutput($input->id, 'probed');
    }
}

/** @implements Action<NoteInput, NoteOutput> */
#[Operation('probes.installation', Permission::Manage, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final class InstallationProbe implements Action
{
    use DoesWhatATestAsks;
}

/** @implements Action<NoteInput, NoteOutput> */
#[Operation('probes.read_installation', Permission::Read, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final class InstallationReadProbe implements Action
{
    use DoesWhatATestAsks;
}

/** @implements Action<NoteInput, NoteOutput> */
#[Operation('probes.account', Permission::Manage, scope: Scope::Account)]
final class AccountProbe implements Action
{
    use DoesWhatATestAsks;
}

/** @implements Action<NoteInput, NoteOutput> */
#[Operation('probes.guest', Permission::Manage, scope: Scope::Account)]
final class GuestProbe implements Action
{
    use DoesWhatATestAsks;
}

final readonly class LinkInput implements Input
{
    public function __construct(#[Text(100)] public string $token, #[Text(254)] public string $email) {}
}

/** @implements Action<LinkInput, NoteOutput> */
#[Operation('probes.use_link', Permission::Manage, scope: Scope::Account)]
final readonly class UseLink implements Action
{
    public function __construct(private InvitationLinks $links) {}

    protected function handle(LinkInput $input, Changes $changes): NoteOutput
    {
        $invitation = $this->links->consume($input->token, $input->email);
        $changes->of('invitation', $invitation->id);

        return new NoteOutput($invitation->id, 'used');
    }
}

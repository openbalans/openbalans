<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Actions\SignIns\AppQuestion;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\LinkTries;
use Openbalans\Core\Invitations\Newcomers;

/**
 * Checks the password that a guest with a link chose, and gives the secret for their authenticator app. Stores neither.
 *
 * @implements Action<StartAppInput, StartAppOutcome>
 */
#[Operation('invitations.start_app', Permission::Manage, scope: Scope::Installation)]
final readonly class StartAppForLink implements Action
{
    public function __construct(private LinkTries $tries, private Newcomers $newcomers) {}

    protected function handle(StartAppInput $input, Changes $changes): StartAppOutcome
    {
        $result = $this->tries->start($input->token, $changes, fn (): AppQuestion => $this->newcomers->startApp($input->token, $input->name, $input->email, $input->password));

        return $result instanceof LinkFailure ? new StartAppOutcome(null, $result) : new StartAppOutcome($result, null);
    }
}

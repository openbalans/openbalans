<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Invitations\LinkFailure;
use Openbalans\Core\Actions\Invitations\StartAppOutcome;
use Openbalans\Core\Actions\SignIns\AppQuestion;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\LinkTries;
use Openbalans\Core\Invitations\Recovery;

/**
 * Checks a new password and gives a secret for a new app.
 *
 * @implements Action<StartRecoveryAppInput, StartAppOutcome>
 */
#[Operation('users.start_recovery_app', Permission::Manage, scope: Scope::Installation)]
final readonly class StartRecoveryApp implements Action
{
    public function __construct(private LinkTries $tries, private Recovery $recovery) {}

    protected function handle(StartRecoveryAppInput $input, Changes $changes): StartAppOutcome
    {
        $result = $this->tries->start($input->token, $changes, fn (): AppQuestion => $this->recovery->startApp($input->token, $input->password));

        return $result instanceof LinkFailure ? new StartAppOutcome(null, $result) : new StartAppOutcome($result, null);
    }
}

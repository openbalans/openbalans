<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Invitations\StartAppOutcome;
use Openbalans\Platform\Actions\SignIns\AppQuestion;
use Openbalans\Platform\Invitations\LinkTries;
use Openbalans\Platform\Invitations\Recovery;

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

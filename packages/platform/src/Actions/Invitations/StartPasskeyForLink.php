<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;
use Openbalans\Platform\Actions\SignIns\StartPasskey;
use Openbalans\Platform\Installation\AppUrl;
use Openbalans\Platform\Invitations\LinkTries;
use Openbalans\Platform\Invitations\Newcomers;

/**
 * Gives a guest with a link something to sign with a new passkey. Checks first whether the link can make this account, so no
 * device keeps a passkey that is of no use.
 *
 * @implements Action<StartPasskeyInput, StartPasskeyOutcome>
 */
#[Operation('invitations.start_passkey', Permission::Manage, scope: Scope::Installation)]
final readonly class StartPasskeyForLink implements Action
{
    public function __construct(private LinkTries $tries, private Newcomers $newcomers, private AppUrl $appUrl) {}

    protected function handle(StartPasskeyInput $input, Changes $changes): StartPasskeyOutcome
    {
        if (! $this->appUrl->allowsPasskeys()) {
            throw new Refused(StartPasskey::UNAVAILABLE);
        }

        $result = $this->tries->start($input->token, $changes, fn (): PasskeyQuestion => $this->newcomers->startPasskey($input->token, $input->name, $input->email));

        return $result instanceof LinkFailure ? new StartPasskeyOutcome(null, $result) : new StartPasskeyOutcome($result, null);
    }
}

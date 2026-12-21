<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Actions\SignIns\PasskeyQuestion;
use Openbalans\Core\Actions\SignIns\StartPasskey;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Installation\AppUrl;
use Openbalans\Core\Invitations\LinkTries;
use Openbalans\Core\Invitations\Newcomers;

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

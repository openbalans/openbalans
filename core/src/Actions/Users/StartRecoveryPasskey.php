<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Invitations\LinkFailure;
use Openbalans\Core\Actions\Invitations\LinkInput;
use Openbalans\Core\Actions\Invitations\StartPasskeyOutcome;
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
use Openbalans\Core\Invitations\Recovery;

/**
 * Gives something to sign with a new passkey.
 *
 * @implements Action<LinkInput, StartPasskeyOutcome>
 */
#[Operation('users.start_recovery_passkey', Permission::Manage, scope: Scope::Installation)]
final readonly class StartRecoveryPasskey implements Action
{
    public function __construct(private LinkTries $tries, private Recovery $recovery, private AppUrl $appUrl) {}

    protected function handle(LinkInput $input, Changes $changes): StartPasskeyOutcome
    {
        if (! $this->appUrl->allowsPasskeys()) {
            throw new Refused(StartPasskey::UNAVAILABLE);
        }

        $result = $this->tries->start($input->token, $changes, fn (): PasskeyQuestion => $this->recovery->startPasskey($input->token));

        return $result instanceof LinkFailure ? new StartPasskeyOutcome(null, $result) : new StartPasskeyOutcome($result, null);
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Invitations\LinkInput;
use Openbalans\Platform\Actions\Invitations\StartPasskeyOutcome;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;
use Openbalans\Platform\Actions\SignIns\StartPasskey;
use Openbalans\Platform\Installation\AppUrl;
use Openbalans\Platform\Invitations\LinkTries;
use Openbalans\Platform\Invitations\Recovery;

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

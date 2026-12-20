<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Invitations\LinkTries;
use Openbalans\Platform\Invitations\Newcomers;
use Openbalans\Platform\SignIns\NewMethod;

/**
 * Makes an account with a complete sign-in method, gives what the link promised and signs in: all or nothing.
 *
 * @implements Action<AcceptAsNewInput, AcceptedAsNew>
 */
#[Operation('invitations.accept_as_new', Permission::Manage, scope: Scope::Installation)]
final readonly class AcceptAsNew implements Action
{
    public function __construct(private LinkTries $tries, private Newcomers $newcomers) {}

    protected function handle(AcceptAsNewInput $input, Changes $changes): AcceptedAsNew
    {
        $method = new NewMethod($input->password, $input->appSecret, $input->code, $input->passkey);
        $result = $this->tries->run($input->token, $changes, fn (): AcceptedAsNew => $this->newcomers->accept($input->token, $input->name, $input->email, $method, $changes));

        return $result instanceof LinkFailure ? new AcceptedAsNew(null, null, [], null, $result) : $result;
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Invitations\LinkTries;
use Openbalans\Core\Invitations\Newcomers;
use Openbalans\Core\SignIns\NewMethod;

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

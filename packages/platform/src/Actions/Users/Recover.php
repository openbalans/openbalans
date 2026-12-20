<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Invitations\LinkTries;
use Openbalans\Platform\Invitations\Recovery;

/**
 * Replaces every sign-in method of an account, and signs in. Without proof that it is theirs, somebody gets into no administration until an owner there agrees.
 *
 * @implements Action<RecoverInput, Recovered>
 */
#[Operation('users.recover', Permission::Manage, scope: Scope::Installation)]
final readonly class Recover implements Action
{
    public function __construct(private LinkTries $tries, private Recovery $recovery) {}

    protected function handle(RecoverInput $input, Changes $changes): Recovered
    {
        $result = $this->tries->run($input->token, $changes, fn (): Recovered => $this->recovery->recover($input, $changes));

        return $result instanceof LinkFailure ? new Recovered(null, [], 0, $result) : $result;
    }
}

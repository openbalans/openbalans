<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\SignIns\SignIns;

/** @implements Action<NoInput, EndedSignIn> */
#[Operation('sign_in.sign_out', Permission::Manage, scope: Scope::Account)]
final readonly class SignOut implements Action
{
    public function __construct(private SignIns $signIns) {}

    protected function handle(NoInput $input, Changes $changes): EndedSignIn
    {
        $signIn = $this->signIns->current();
        $this->signIns->revoke($signIn);
        $changes->of('sign_in', $signIn->id)->changed('is_revoked', false, true);

        return new EndedSignIn($signIn->id);
    }
}

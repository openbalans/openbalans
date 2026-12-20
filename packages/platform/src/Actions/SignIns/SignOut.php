<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\SignIns\SignIns;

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

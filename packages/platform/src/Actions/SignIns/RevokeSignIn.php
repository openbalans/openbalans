<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\SignIns\SignIns;

/**
 * For a sign-in of the person who asks, such as one on a lost phone.
 *
 * @implements Action<RevokeInput, EndedSignIn>
 */
#[Operation('sign_in.revoke', Permission::Manage, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class RevokeSignIn implements Action
{
    public function __construct(private SignIns $signIns) {}

    protected function handle(RevokeInput $input, Changes $changes): EndedSignIn
    {
        $signIn = $this->signIns->find($input->signIn);
        $this->signIns->revoke($signIn);
        $changes->of('sign_in', $signIn->id)->changed('is_revoked', false, true);

        return new EndedSignIn($signIn->id);
    }
}

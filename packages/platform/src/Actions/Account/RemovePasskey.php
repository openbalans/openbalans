<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\SignIns\OwnMethods;

/**
 * Such as one on a lost phone.
 *
 * @implements Action<RemovePasskeyInput, SignInOutcome>
 */
#[Operation('account.remove_passkey', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class RemovePasskey implements Action
{
    public function __construct(private OwnMethods $own) {}

    protected function handle(RemovePasskeyInput $input, Changes $changes): SignInOutcome
    {
        $person = $this->own->lock();
        $passkey = $this->own->passkey($person, $input->passkey);
        $passkey->delete();
        $this->own->keepOne($person);
        $changes->of('passkey', $passkey->id)->changed('exists', true, false);

        return $this->own->finish();
    }
}

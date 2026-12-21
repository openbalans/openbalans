<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\SignIns\OwnMethods;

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

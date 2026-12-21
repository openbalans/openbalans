<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\SignIns\NewMethod;
use Openbalans\Core\SignIns\NewMethods;
use Openbalans\Core\SignIns\OwnMethods;
use Openbalans\Core\SignIns\ProvenMethod;
use Openbalans\Core\SignIns\SetupFor;

/**
 * Next to every method there is.
 *
 * @implements Action<AddPasskeyInput, AddedPasskey>
 */
#[Operation('account.add_passkey', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class AddPasskey implements Action
{
    public function __construct(private OwnMethods $own, private NewMethods $methods) {}

    protected function handle(AddPasskeyInput $input, Changes $changes): AddedPasskey
    {
        $person = $this->own->person();
        $sent = new NewMethod(null, null, null, $input->passkey);
        $method = $this->own->check(fn (): ProvenMethod => $this->methods->prove($sent, SetupFor::user($person->id), $person->name, $person->email));
        $passkey = $this->methods->store($this->own->lock(), $method, $input->name)->id ?? 0;
        $changes->of('passkey', $passkey)->changed('exists', false, true);

        return new AddedPasskey($passkey, $this->own->finish());
    }
}

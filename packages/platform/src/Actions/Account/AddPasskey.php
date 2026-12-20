<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\SignIns\NewMethod;
use Openbalans\Platform\SignIns\NewMethods;
use Openbalans\Platform\SignIns\OwnMethods;
use Openbalans\Platform\SignIns\ProvenMethod;
use Openbalans\Platform\SignIns\SetupFor;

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

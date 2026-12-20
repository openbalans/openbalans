<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\SignIns\NewMethods;
use Openbalans\Platform\SignIns\OwnMethods;
use Openbalans\Platform\SignIns\ProvenMethod;

/**
 * The fresh sign-in proves who it is, so it does not ask for the old password: somebody with a passkey may have forgotten it.
 *
 * @implements Action<ChangePasswordInput, SignInOutcome>
 */
#[Operation('account.change_password', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class ChangePassword implements Action
{
    public function __construct(private OwnMethods $own, private NewMethods $methods) {}

    protected function handle(ChangePasswordInput $input, Changes $changes): SignInOutcome
    {
        $person = $this->own->person();
        $this->own->needPassword($person);
        $method = $this->own->check(fn (): ProvenMethod => $this->methods->newPassword($input->password, $person->name, $person->email));
        $person = $this->own->lock();
        $this->own->needPassword($person);
        $this->methods->store($person, $method);
        $changes->of('user', $person->id)->changed('has_new_password', false, true);

        return $this->own->finish();
    }
}

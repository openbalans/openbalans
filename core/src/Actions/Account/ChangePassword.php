<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\SignIns\NewMethods;
use Openbalans\Core\SignIns\OwnMethods;
use Openbalans\Core\SignIns\ProvenMethod;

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

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\NewMethod;
use Openbalans\Core\SignIns\NewMethods;
use Openbalans\Core\SignIns\OwnMethods;
use Openbalans\Core\SignIns\ProvenMethod;
use Openbalans\Core\SignIns\SetupFor;

/**
 * Replaces the app, or gives somebody with only passkeys a password and an app at once.
 *
 * @implements Action<SetAppInput, SignInOutcome>
 */
#[Operation('account.set_app', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class SetApp implements Action
{
    public function __construct(private OwnMethods $own, private NewMethods $methods) {}

    protected function handle(SetAppInput $input, Changes $changes): SignInOutcome
    {
        $person = $this->own->person();
        $this->own->expectPassword($person, $input->password);
        $method = $this->own->check(fn (): ProvenMethod => $this->prove($input, $person));
        $person = $this->own->lock();
        $this->own->expectPassword($person, $input->password);
        $this->methods->store($person, $method);
        $changes->of('user', $person->id)->changed('has_new_app', false, true);

        if ($input->password !== null) {
            $changes->changed('has_password', false, true);
        }

        return $this->own->finish();
    }

    private function prove(SetAppInput $input, User $person): ProvenMethod
    {
        $for = SetupFor::user($person->id);

        return $input->password === null
            ? $this->methods->proveApp($input->appSecret, $input->code, $for)
            : $this->methods->prove(new NewMethod($input->password, $input->appSecret, $input->code, null), $for, $person->name, $person->email);
    }
}

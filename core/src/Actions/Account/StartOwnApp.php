<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Actions\SignIns\AppQuestion;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\SignIns\NewMethods;
use Openbalans\Core\SignIns\OwnMethods;
use Openbalans\Core\SignIns\SetupFor;

/**
 * Gives a secret for a new app. Stores nothing, so the old app keeps working.
 *
 * @implements Action<StartOwnAppInput, AppQuestion>
 */
#[Operation('account.start_app', Permission::Manage, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class StartOwnApp implements Action
{
    public function __construct(private OwnMethods $own, private NewMethods $methods) {}

    protected function handle(StartOwnAppInput $input, Changes $changes): AppQuestion
    {
        $person = $this->own->person();
        $this->own->expectPassword($person, $input->password);
        $this->own->concludeWithoutChange($changes->of('user', $person->id), 'asked');

        return $this->own->check(fn (): AppQuestion => $this->methods->startApp(SetupFor::user($person->id), $person->name, $person->email, $input->password));
    }
}

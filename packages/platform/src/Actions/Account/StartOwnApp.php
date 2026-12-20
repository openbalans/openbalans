<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\SignIns\AppQuestion;
use Openbalans\Platform\SignIns\NewMethods;
use Openbalans\Platform\SignIns\OwnMethods;
use Openbalans\Platform\SignIns\SetupFor;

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

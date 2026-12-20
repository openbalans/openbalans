<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\OwnMethods;

/**
 * The password and the app together, because one is of no use without the other.
 *
 * @implements Action<NoInput, SignInOutcome>
 */
#[Operation('account.remove_password', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class RemovePassword implements Action
{
    public function __construct(private OwnMethods $own) {}

    protected function handle(NoInput $input, Changes $changes): SignInOutcome
    {
        $person = $this->own->lock();
        $this->own->needPassword($person);
        $person->forceFill(User::WITHOUT_PASSWORD)->save();
        $this->own->keepOne($person);
        $changes->of('user', $person->id)->changed('has_password', true, false);

        return $this->own->finish();
    }
}

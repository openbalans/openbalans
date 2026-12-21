<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\OwnMethods;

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

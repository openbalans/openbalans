<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\Confirmation;
use Openbalans\Core\SignIns\PasswordRoute;

/**
 * Proves again who is there, for actions with needsFreshSignIn (SEC-3).
 *
 * @implements Action<ConfirmInput, SignInOutcome>
 */
#[Operation('sign_in.confirm', Permission::Manage, scope: Scope::Account)]
final readonly class ConfirmSignIn implements Action
{
    public function __construct(private PasswordRoute $route, private Confirmation $confirmation, private CurrentUser $user) {}

    protected function handle(ConfirmInput $input, Changes $changes): SignInOutcome
    {
        $email = User::query()->findOrFail($this->user->id())->email;
        $try = $this->route->try($email, $input->password, $input->code, isConfirming: true);

        return $this->confirmation->finish($try, $changes);
    }
}

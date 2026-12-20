<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Members\CurrentUser;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\Confirmation;
use Openbalans\Platform\SignIns\PasswordRoute;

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

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\SignIns\Confirmation;
use Openbalans\Core\SignIns\PasskeyRoute;

/**
 * As sign_in.confirm, for somebody with a passkey (SEC-3).
 *
 * @implements Action<PasskeyInput, SignInOutcome>
 */
#[Operation('sign_in.confirm_with_passkey', Permission::Manage, scope: Scope::Account)]
final readonly class ConfirmWithPasskey implements Action
{
    public function __construct(private PasskeyRoute $route, private Confirmation $confirmation, private CurrentUser $user) {}

    protected function handle(PasskeyInput $input, Changes $changes): SignInOutcome
    {
        return $this->confirmation->finish($this->route->try($input->answer, $this->user->id()), $changes);
    }
}

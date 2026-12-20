<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Members\CurrentUser;
use Openbalans\Platform\SignIns\Confirmation;
use Openbalans\Platform\SignIns\PasskeyRoute;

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

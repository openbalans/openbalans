<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Installation\AppUrl;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\SignIns\PasskeyRoute;

/**
 * Gives somebody who is signed in something to sign with one of their passkeys.
 *
 * @implements Action<NoInput, PasskeyQuestion>
 */
#[Operation('sign_in.start_passkey_confirmation', Permission::Manage, scope: Scope::Account)]
final readonly class StartPasskeyConfirmation implements Action
{
    public function __construct(private PasskeyRoute $route, private CurrentUser $user, private AppUrl $appUrl) {}

    protected function handle(NoInput $input, Changes $changes): PasskeyQuestion
    {
        if (! $this->appUrl->allowsPasskeys()) {
            throw new Refused(StartPasskey::UNAVAILABLE);
        }

        $changes->of('user', $this->user->id());

        return new PasskeyQuestion($this->route->askToConfirm($this->user->id()));
    }
}

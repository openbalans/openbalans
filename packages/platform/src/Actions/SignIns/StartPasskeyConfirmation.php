<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\Installation\AppUrl;
use Openbalans\Platform\Members\CurrentUser;
use Openbalans\Platform\SignIns\PasskeyRoute;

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

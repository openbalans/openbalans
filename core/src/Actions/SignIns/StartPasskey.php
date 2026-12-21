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
use Openbalans\Core\SignIns\PasskeyRoute;

/**
 * Gives a guest something to sign. Not logged: nobody is known yet, and a stranger could fill the log with it.
 *
 * @implements Action<NoInput, PasskeyQuestion>
 */
#[Operation('sign_in.start_passkey', Permission::Manage, scope: Scope::Installation)]
final readonly class StartPasskey implements Action
{
    /** The browser has no passkeys for this address: it needs a name, and HTTPS unless it is localhost. */
    public const string UNAVAILABLE = 'passkeys_unavailable';

    public function __construct(private PasskeyRoute $route, private AppUrl $appUrl) {}

    protected function handle(NoInput $input, Changes $changes): PasskeyQuestion
    {
        if (! $this->appUrl->allowsPasskeys()) {
            throw new Refused(self::UNAVAILABLE);
        }

        $changes->of('installation', 1)->concluded('asked', isRepeat: true);

        return new PasskeyQuestion($this->route->ask());
    }
}

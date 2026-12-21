<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\SignIns\PasskeyRoute;
use Openbalans\Core\SignIns\SignIns;

/**
 * The passkey says who it is, so nobody types an email address. Every failure gives the same answer.
 *
 * @implements Action<PasskeyInput, SignInOutcome>
 */
#[Operation('sign_in.with_passkey', Permission::Manage, scope: Scope::Installation)]
final readonly class SignInWithPasskey implements Action
{
    public function __construct(private PasskeyRoute $route, private SignIns $signIns) {}

    protected function handle(PasskeyInput $input, Changes $changes): SignInOutcome
    {
        $try = $this->route->try($input->answer);
        $try->describe($changes->of($try->user === null ? 'installation' : 'user', $try->user ?? 1));

        return $try->isAccepted() && $try->user !== null ? new SignInOutcome($this->signIns->open($try->user, 'passkey'), null, null) : $try->failure();
    }
}

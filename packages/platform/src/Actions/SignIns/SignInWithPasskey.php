<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\SignIns\PasskeyRoute;
use Openbalans\Platform\SignIns\SignIns;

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
        $changes->of($try->user === null ? 'installation' : 'user', $try->user ?? 1)->concluded($try->result->value, $try->isRepeat);

        return $try->isAccepted() && $try->user !== null ? new SignInOutcome($this->signIns->open($try->user, 'passkey'), null, null) : $try->failure();
    }
}

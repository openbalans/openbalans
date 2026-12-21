<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Actions\SignIns\PasskeyQuestion;
use Openbalans\Core\Actions\SignIns\StartPasskey;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Installation\AppUrl;
use Openbalans\Core\Models\Passkey;
use Openbalans\Core\SignIns\NewMethods;
use Openbalans\Core\SignIns\OwnMethods;
use Openbalans\Core\SignIns\SetupFor;

/**
 * Gives something to sign with a new passkey.
 *
 * @implements Action<NoInput, PasskeyQuestion>
 */
#[Operation('account.start_passkey', Permission::Manage, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class StartOwnPasskey implements Action
{
    public function __construct(private OwnMethods $own, private NewMethods $methods, private AppUrl $appUrl) {}

    protected function handle(NoInput $input, Changes $changes): PasskeyQuestion
    {
        if (! $this->appUrl->allowsPasskeys()) {
            throw new Refused(StartPasskey::UNAVAILABLE);
        }

        $person = $this->own->person();
        $this->own->concludeWithoutChange($changes->of('user', $person->id), 'asked');

        return $this->methods->startPasskey(SetupFor::user($person->id), $person->name, $person->email, $person->webauthn_handle, Passkey::idsOf($person->id));
    }
}

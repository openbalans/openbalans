<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;
use Openbalans\Platform\Actions\SignIns\StartPasskey;
use Openbalans\Platform\Installation\AppUrl;
use Openbalans\Platform\Models\Passkey;
use Openbalans\Platform\SignIns\NewMethods;
use Openbalans\Platform\SignIns\OwnMethods;
use Openbalans\Platform\SignIns\SetupFor;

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

<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\SignIns\OwnMethods;
use Openbalans\Platform\SignIns\RecoveryCodes;

/**
 * The old ones stop working.
 *
 * @implements Action<NoInput, NewRecoveryCodes>
 */
#[Operation('account.renew_recovery_codes', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class RenewRecoveryCodes implements Action
{
    public function __construct(private OwnMethods $own, private RecoveryCodes $codes) {}

    protected function handle(NoInput $input, Changes $changes): NewRecoveryCodes
    {
        $person = $this->own->lock();
        $codes = $this->codes->renew($person->id);
        $changes->of('user', $person->id)->changed('has_new_recovery_codes', false, true);

        return new NewRecoveryCodes($codes, $this->own->finish());
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\SignIns\OwnMethods;
use Openbalans\Core\SignIns\RecoveryCodes;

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

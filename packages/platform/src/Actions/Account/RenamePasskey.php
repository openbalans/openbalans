<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\SignIns\OwnMethods;

/**
 * Changes nothing about who can sign in, so every sign-in stays. The log leaves the names out, because people choose those.
 *
 * @implements Action<RenamePasskeyInput, NamedPasskey>
 */
#[Operation('account.rename_passkey', Permission::Manage, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class RenamePasskey implements Action
{
    public function __construct(private OwnMethods $own) {}

    protected function handle(RenamePasskeyInput $input, Changes $changes): NamedPasskey
    {
        $passkey = $this->own->passkey($this->own->lock(), $input->passkey);
        $this->own->concludeWithoutChange($changes->of('passkey', $passkey->id), 'renamed');
        $passkey->update(['name' => $input->name]);

        return new NamedPasskey($passkey->id, $passkey->name);
    }
}

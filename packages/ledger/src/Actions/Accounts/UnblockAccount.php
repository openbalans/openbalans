<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Accounts;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\LedgerLock;

/**
 * Opens a blocked account again.
 *
 * @implements Action<AccountInput, AccountOutput>
 */
#[Operation('accounts.unblock', Permission::Manage)]
final readonly class UnblockAccount implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(AccountInput $input, Changes $changes): AccountOutput
    {
        $account = $this->ledger->account($input->account);
        $changes->of('account', $account->uuid)->changed('blocked', $account->blocked_at !== null, false);
        $account->update(['blocked_at' => null]);

        return AccountOutput::of($account);
    }
}

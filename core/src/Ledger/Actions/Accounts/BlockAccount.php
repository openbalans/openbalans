<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Illuminate\Support\Facades\Date;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\JournalRules;
use Openbalans\Core\Ledger\LedgerLock;

/**
 * No new final entries on this account, which has no open journal. What is there stays.
 *
 * @implements Action<AccountInput, AccountOutput>
 */
#[Operation('accounts.block', Permission::Manage)]
final readonly class BlockAccount implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(AccountInput $input, Changes $changes): AccountOutput
    {
        $account = $this->ledger->account($input->account);
        JournalRules::refuseOpenJournal($account, 'account');
        $changes->of('account', $account->uuid)->changed('blocked', $account->blocked_at !== null, true);
        $account->update(['blocked_at' => $account->blocked_at ?? Date::now()]);

        return AccountOutput::of($account);
    }
}

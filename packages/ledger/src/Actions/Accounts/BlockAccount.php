<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Accounts;

use Illuminate\Support\Facades\Date;
use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\JournalRules;
use Openbalans\Ledger\LedgerLock;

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

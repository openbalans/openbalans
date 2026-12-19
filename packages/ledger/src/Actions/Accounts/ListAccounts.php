<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Accounts;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\LedgerLock;
use Openbalans\Ledger\Models\Account;

use function array_values;

/** @implements Action<ListAccountsInput, AccountList> */
#[Operation('accounts.list', Permission::Read)]
final readonly class ListAccounts implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(ListAccountsInput $input, Changes $changes): AccountList
    {
        $changes->of('administration', $this->ledger->administrationId());
        // Sorted here, because databases order text in different ways.
        $accounts = Account::query()->with('rgsMappings')->get()->sortBy('code', SORT_NATURAL)->map(AccountOutput::of(...));

        return new AccountList(array_values($accounts->all()));
    }
}

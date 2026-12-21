<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\Account;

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

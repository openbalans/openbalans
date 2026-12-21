<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\Code;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\Account;

/** @implements Action<CreateAccountInput, AccountOutput> */
#[Operation('accounts.create', Permission::Manage)]
final readonly class CreateAccount implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(CreateAccountInput $input, Changes $changes): AccountOutput
    {
        $this->ledger->administration();
        $code = Code::of($input->code);
        Code::refuseTaken(Account::query(), $code);

        $account = Account::query()->create(['code' => $code, 'name' => $input->name, 'type' => $input->type, 'normal_side' => $input->normalSide]);
        $changes->of('account', $account->uuid)
            ->changed('code', null, $code)
            ->changed('name', null, $input->name)
            ->changed('type', null, $input->type->value)
            ->changed('normal_side', null, $input->normalSide->value);

        return AccountOutput::of($account);
    }
}

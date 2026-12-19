<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Accounts;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\Code;
use Openbalans\Ledger\LedgerLock;
use Openbalans\Ledger\Models\Account;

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

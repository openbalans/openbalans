<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Code;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\AccountRgsMapping;
use Openbalans\Core\Ledger\Models\Journal;

/** @implements Action<UpdateAccountInput, AccountOutput> */
#[Operation('accounts.update', Permission::Manage)]
final readonly class UpdateAccount implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(UpdateAccountInput $input, Changes $changes): AccountOutput
    {
        $account = $this->ledger->account($input->account);
        $code = Code::of($input->code);
        $this->checkUse($account, $code, $input->type);
        $this->checkType($account, $input->type);

        if ($code !== $account->code) {
            Code::refuseTaken(Account::query(), $code);
        }

        $changes->of('account', $account->uuid);

        foreach ([
            'code' => [$account->code, $code],
            'name' => [$account->name, $input->name],
            'type' => [$account->type->value, $input->type->value],
            'normal_side' => [$account->normal_side->value, $input->normalSide->value],
        ] as $field => [$old, $new]) {
            if ($old !== $new) {
                $changes->changed($field, $old, $new);
            }
        }

        $account->update(['code' => $code, 'name' => $input->name, 'type' => $input->type, 'normal_side' => $input->normalSide]);

        return AccountOutput::of($account);
    }

    private function checkUse(Account $account, string $code, AccountType $type): void
    {
        $field = match (true) {
            $code !== $account->code => 'code',
            $type !== $account->type => 'type',
            default => null,
        };

        if ($field !== null && $account->isInFinalEntry()) {
            throw LedgerRefusal::of(LedgerRefusal::ACCOUNT_IN_USE, $field);
        }
    }

    private function checkType(Account $account, AccountType $type): void
    {
        if ($account->rgsMappings()->get()->contains(fn (AccountRgsMapping $mapping): bool => $mapping->rgs_code[0] !== $type->rgsLetter())) {
            throw LedgerRefusal::of(LedgerRefusal::TYPE_DOES_NOT_FIT_RGS_CODE, 'type');
        }

        if (! $type->isBalanceSheet() && Journal::query()->where('offset_account_id', $account->id)->exists()) {
            throw LedgerRefusal::of(LedgerRefusal::TYPE_DOES_NOT_FIT_JOURNAL, 'type');
        }
    }
}

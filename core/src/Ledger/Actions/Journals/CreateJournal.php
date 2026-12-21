<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Journals;

use InvalidArgumentException;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Code;
use Openbalans\Core\Ledger\JournalRules;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\Journal;

use function array_filter;

/** @implements Action<CreateJournalInput, JournalOutput> */
#[Operation('journals.create', Permission::Manage)]
final readonly class CreateJournal implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(CreateJournalInput $input, Changes $changes): JournalOutput
    {
        $this->ledger->administration();
        $code = Code::of($input->code);
        Code::refuseTaken(Journal::query(), $code);
        $this->checkAccountAndCurrency($input);
        $account = $input->account === null ? null : $this->ledger->account($input->account);
        JournalRules::check($input->type, $account, $input->currency, 'type', 'account', 'currency');

        if ($account instanceof Account && ! $account->type->isBalanceSheet()) {
            throw LedgerRefusal::of(LedgerRefusal::ACCOUNT_NOT_ON_BALANCE_SHEET, 'account');
        }

        $journal = Journal::query()->create([
            'code' => $code, 'name' => $input->name, 'type' => $input->type,
            'offset_account_id' => $account?->id, 'fixed_currency' => $input->currency,
        ]);
        $changes->of('journal', $journal->uuid)
            ->changed('code', null, $code)
            ->changed('name', null, $input->name)
            ->changed('type', null, $input->type->value)
            ->changed('account', null, $account?->uuid)
            ->changed('currency', null, $input->currency);

        return JournalOutput::of($journal);
    }

    private function checkAccountAndCurrency(CreateJournalInput $input): void
    {
        $hasAccount = $input->type->hasAccount();
        $fields = array_filter([
            'account' => ($input->account !== null) === $hasAccount ? null : ($hasAccount ? 'required' : 'invalid'),
            'currency' => ($input->currency !== null) === $hasAccount ? null : ($hasAccount ? 'required' : 'invalid'),
        ]);

        if ($fields === [] && $input->currency !== null && ! $this->isCurrency($input->currency)) {
            $fields = ['currency' => 'invalid'];
        }

        if ($fields !== []) {
            throw new Refused(Refused::INVALID_INPUT, $fields);
        }
    }

    private function isCurrency(string $code): bool
    {
        try {
            return Currency::of($code)->code === $code;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}

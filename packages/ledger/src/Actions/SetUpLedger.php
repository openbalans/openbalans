<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Ledger\Actions\FiscalYears\FiscalYearOutput;
use Openbalans\Ledger\DefaultChart;
use Openbalans\Ledger\FiscalYears;
use Openbalans\Ledger\LedgerLock;
use Openbalans\Ledger\Models\Account;
use Openbalans\Ledger\Models\FiscalYear;
use Openbalans\Ledger\Models\Journal;

use function app;
use function count;

/**
 * Gives a new administration its chart of accounts, journals and first fiscal year. The names are in the current language.
 *
 * @implements Action<SetUpLedgerInput, SetUpLedgerOutput>
 */
#[Operation('ledger.set_up', Permission::Manage)]
final readonly class SetUpLedger implements Action
{
    public function __construct(private LedgerLock $ledger, private DefaultChart $chart, private FiscalYears $years) {}

    protected function handle(SetUpLedgerInput $input, Changes $changes): SetUpLedgerOutput
    {
        $administration = $this->ledger->administration();

        if (Account::query()->exists() || Journal::query()->exists() || FiscalYear::query()->exists()) {
            throw new Refused(LedgerRefusal::ALREADY_SET_UP);
        }

        $changes->of('administration', $administration->id)->changed('legal_form', $administration->legal_form?->value, $input->legalForm->value);
        $administration->update(['legal_form' => $input->legalForm]);
        $accounts = $this->chart->createAccounts($input->legalForm);
        $journals = $this->chart->createJournals($accounts);
        $year = FiscalYearOutput::of($this->years->create($input->startsOn, $input->endsOn));
        $changes->changed('accounts', 0, count($accounts))->changed('journals', 0, $journals)
            ->changed('starts_on', null, $year->startsOn)->changed('ends_on', null, $year->endsOn)
            ->changed('language', null, app()->getLocale())->changed('rgs_version', null, DefaultChart::RGS_VERSION);

        return new SetUpLedgerOutput(count($accounts), $journals, $year->label, count($year->periods), $year->warning);
    }
}

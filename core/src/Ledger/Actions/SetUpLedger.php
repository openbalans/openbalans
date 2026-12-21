<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\FiscalYears\FiscalYearOutput;
use Openbalans\Core\Ledger\DefaultChart;
use Openbalans\Core\Ledger\FiscalYears;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\FiscalYear;
use Openbalans\Core\Ledger\Models\Journal;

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

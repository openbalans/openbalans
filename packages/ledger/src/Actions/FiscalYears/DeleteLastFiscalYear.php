<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\FiscalYears;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\FiscalYears;

/**
 * With its periods, and only while none of them is closed or has an entry. It names the year, so asking twice does not remove two.
 *
 * @implements Action<DeleteLastFiscalYearInput, FiscalYearOutput>
 */
#[Operation('fiscal_years.delete_last', Permission::Manage)]
final readonly class DeleteLastFiscalYear implements Action
{
    public function __construct(private FiscalYears $years) {}

    protected function handle(DeleteLastFiscalYearInput $input, Changes $changes): FiscalYearOutput
    {
        $year = $this->years->deleteLast($input->fiscalYear);
        $changes->of('fiscal_year', $year->uuid)->changed('starts_on', $year->starts_on, null)->changed('ends_on', $year->ends_on, null);

        return FiscalYearOutput::of($year);
    }
}

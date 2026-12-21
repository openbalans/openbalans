<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\FiscalYears;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\FiscalYears;

/**
 * With its periods: calendar months, and a part of a month at the start or end only.
 *
 * @implements Action<CreateFiscalYearInput, FiscalYearOutput>
 */
#[Operation('fiscal_years.create', Permission::Manage)]
final readonly class CreateFiscalYear implements Action
{
    public function __construct(private FiscalYears $years) {}

    protected function handle(CreateFiscalYearInput $input, Changes $changes): FiscalYearOutput
    {
        $year = $this->years->create($input->startsOn, $input->endsOn);
        $changes->of('fiscal_year', $year->uuid)->changed('starts_on', null, $year->starts_on)->changed('ends_on', null, $year->ends_on);

        return FiscalYearOutput::of($year);
    }
}

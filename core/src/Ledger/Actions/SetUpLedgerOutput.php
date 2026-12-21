<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class SetUpLedgerOutput implements Output
{
    /**
     * @param  int  $accounts  how many were created, as with the journals and periods
     * @param  string  $fiscalYear  its label
     * @param  string|null  $warning  a code, see FiscalYearOutput
     */
    public function __construct(
        public int $accounts,
        public int $journals,
        public string $fiscalYear,
        public int $periods,
        public ?string $warning,
    ) {}
}

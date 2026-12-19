<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\FiscalYears;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

final readonly class DeleteLastFiscalYearInput implements Input
{
    public function __construct(
        #[Text(MaxLength::ID)] public string $fiscalYear,
    ) {}
}

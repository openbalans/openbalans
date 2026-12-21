<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\FiscalYears;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Ledger\Actions\MaxLength;

/** Dates as YYYY-MM-DD, both inside the year. */
final readonly class CreateFiscalYearInput implements Input
{
    public function __construct(
        #[Text(MaxLength::DATE)] public string $startsOn,
        #[Text(MaxLength::DATE)] public string $endsOn,
    ) {}
}

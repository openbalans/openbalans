<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\FiscalYears;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

/** Dates as YYYY-MM-DD, both inside the year. */
final readonly class CreateFiscalYearInput implements Input
{
    public function __construct(
        #[Text(MaxLength::DATE)] public string $startsOn,
        #[Text(MaxLength::DATE)] public string $endsOn,
    ) {}
}

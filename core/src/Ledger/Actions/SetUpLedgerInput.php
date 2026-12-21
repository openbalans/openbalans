<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions;

use Openbalans\Core\Actions\Administrations\LegalForm;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

/** The dates of the first fiscal year, as YYYY-MM-DD. */
final readonly class SetUpLedgerInput implements Input
{
    public function __construct(
        public LegalForm $legalForm,
        #[Text(MaxLength::DATE)] public string $startsOn,
        #[Text(MaxLength::DATE)] public string $endsOn,
    ) {}
}

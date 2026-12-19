<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Platform\Actions\Administrations\LegalForm;

/** The dates of the first fiscal year, as YYYY-MM-DD. */
final readonly class SetUpLedgerInput implements Input
{
    public function __construct(
        public LegalForm $legalForm,
        #[Text(MaxLength::DATE)] public string $startsOn,
        #[Text(MaxLength::DATE)] public string $endsOn,
    ) {}
}

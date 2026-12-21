<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Entries;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

final readonly class ListEntriesInput implements Input
{
    /** @param  string|null  $after  the last entry of the previous page */
    public function __construct(
        #[Text(MaxLength::ID)] public ?string $journal = null,
        public ?EntryStatus $status = null,
        #[Text(MaxLength::DATE)] public ?string $fromDate = null,
        #[Text(MaxLength::DATE)] public ?string $untilDate = null,
        #[Text(MaxLength::ID)] public ?string $after = null,
    ) {}
}

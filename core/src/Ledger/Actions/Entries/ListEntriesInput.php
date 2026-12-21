<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Ledger\Actions\MaxLength;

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

<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\ListOf;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Ledger\Actions\MaxLength;

/** Takes the whole content, so the caller also sends what stays the same. The source never changes. */
final readonly class UpdateDraftEntryInput implements Input
{
    /** @param  list<LineInput>  $lines */
    public function __construct(
        #[Text(MaxLength::ID)] public string $entry,
        #[Text(MaxLength::ID)] public string $journal,
        #[Text(MaxLength::DATE)] public string $entryDate,
        #[Text(MaxLength::NAME)] public string $description,
        #[Text(MaxLength::DATE)] public ?string $documentDate = null,
        #[ListOf(LineInput::class, MaxLength::LINES)] public array $lines = [],
    ) {}
}

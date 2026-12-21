<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Entries;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\ListOf;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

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

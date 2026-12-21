<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\ListOf;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Ledger\Actions\MaxLength;

/** Without a source it is a manual entry. A draft may still be out of balance, or have no lines. */
final readonly class DraftEntryInput implements Input
{
    /** @param  list<LineInput>  $lines */
    public function __construct(
        #[Text(MaxLength::ID)] public string $journal,
        #[Text(MaxLength::DATE)] public string $entryDate,
        #[Text(MaxLength::NAME)] public string $description,
        #[Text(MaxLength::DATE)] public ?string $documentDate = null,
        #[Text(MaxLength::SOURCE)] public ?string $sourceType = null,
        #[Text(MaxLength::SOURCE_ID)] public ?string $sourceId = null,
        #[Text(MaxLength::SOURCE)] public ?string $sourceVersion = null,
        #[Text(MaxLength::SOURCE)] public ?string $sourcePart = null,
        #[Text(MaxLength::SOURCE)] public ?string $ruleCode = null,
        #[Text(MaxLength::SOURCE)] public ?string $ruleVersion = null,
        #[ListOf(LineInput::class, MaxLength::LINES)] public array $lines = [],
    ) {}
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Ledger\Models\JournalEntry;

final readonly class EntrySummary implements Output
{
    public function __construct(
        public string $id,
        public EntryStatus $status,
        public ?string $number,
        public string $journal,
        public string $entryDate,
        public string $description,
    ) {}

    public static function of(JournalEntry $entry): self
    {
        return new self($entry->uuid, $entry->status, $entry->displayNumber(), $entry->journal->uuid, $entry->entry_date, $entry->description);
    }
}

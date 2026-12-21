<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Ledger\Entries\EntryChanges;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Ledger\Models\JournalLine;

use function array_values;

final readonly class EntryOutput implements Output
{
    /**
     * @param  string|null  $number  only of a final entry, such as 2026-MEM-00001
     * @param  list<LineOutput>  $lines
     * @param  string  $fingerprint  of what is shown, to send back when posting it
     */
    public function __construct(
        public string $id,
        public EntryStatus $status,
        public EntryKind $kind,
        public ?string $number,
        public string $journal,
        public string $fiscalYear,
        public string $entryDate,
        public ?string $documentDate,
        public string $description,
        public SourceOutput $source,
        public OriginOutput $origin,
        public ?string $approvedBy,
        public ?string $postedAt,
        public array $lines,
        public string $fingerprint,
    ) {}

    public static function of(JournalEntry $entry): self
    {
        return new self(
            $entry->uuid,
            $entry->status,
            $entry->kind,
            $entry->displayNumber(),
            $entry->journal->uuid,
            $entry->fiscalYear->uuid,
            $entry->entry_date,
            $entry->document_date,
            $entry->description,
            new SourceOutput($entry->source_type, $entry->source_id, $entry->source_version, $entry->source_part, $entry->rule_code, $entry->rule_version),
            new OriginOutput($entry->created_by, $entry->proposed_by, $entry->on_behalf_of, $entry->channel),
            $entry->approved_by,
            $entry->posted_at?->toIso8601ZuluString(),
            array_values($entry->lines->map(fn (JournalLine $line): LineOutput => LineOutput::of($line))->all()),
            EntryChanges::fingerprint($entry),
        );
    }
}

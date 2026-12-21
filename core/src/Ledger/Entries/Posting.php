<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Illuminate\Support\Facades\Date;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\JournalEntry;

use function hash_equals;
use function strtolower;

final readonly class Posting
{
    public function __construct(private LedgerLock $ledger, private EntryOrigin $origin) {}

    /** @param  string  $seen  the fingerprint of what the person saw; a final entry with the same one is a retry */
    public function post(string $uuid, string $seen): JournalEntry
    {
        $entry = $this->ledger->entry($uuid);
        $isSeen = hash_equals(EntryChanges::fingerprint($entry), strtolower($seen));

        // A retry by the same person; somebody else who posted at the same moment is told it is final, and that is logged.
        if ($entry->status === EntryStatus::Final) {
            return $isSeen && $entry->approved_by === $this->origin->requester() ? $entry : throw LedgerRefusal::of(LedgerRefusal::ENTRY_IS_FINAL, 'entry');
        }

        // AI may change a draft between a person checking it and posting it (AI-1).
        if (! $isSeen) {
            throw LedgerRefusal::of(LedgerRefusal::ENTRY_CHANGED_SINCE_SEEN, 'seen');
        }

        // Everything again, because the books may have changed since the draft.
        BookRules::openPeriod($entry->entry_date);
        BookRules::checkJournal($entry->journal);
        BookRules::checkLines($entry->lines);
        BalanceRules::check($entry->lines);

        // Ledger task 3 locks the checksum chain here, before the number series (ADR-0008).
        $number = NumberSeries::next($entry);

        // One update, because the database checks and fixes the entry at that moment (ADR-0002).
        $entry->update(['status' => EntryStatus::Final, 'number' => $number, 'posted_at' => Date::now(), 'approved_by' => $this->origin->requester()]);

        return $entry;
    }
}

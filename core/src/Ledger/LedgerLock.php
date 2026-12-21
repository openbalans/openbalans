<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger;

use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\Journal;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Models\Administration;

use function strtolower;

/**
 * Every write that touches accounts, journals, fiscal years or entries starts with administration(), in the lock order of
 * ADR-0008. So they happen one at a time, and a check still holds when the change is stored.
 */
final readonly class LedgerLock
{
    public function __construct(private CurrentAdministration $current) {}

    public function administrationId(): int
    {
        return $this->current->id();
    }

    public function administration(): Administration
    {
        return Administration::query()->lockForNoKeyUpdate()->findOrFail($this->current->id());
    }

    public function account(string $uuid): Account
    {
        $this->administration();

        return Account::query()->where('uuid', strtolower($uuid))->firstOrFail();
    }

    /** With what is needed to check and show it, draft or final. */
    public function entry(string $uuid): JournalEntry
    {
        $this->administration();

        return JournalEntry::query()->with(JournalEntry::DETAILS)->where('uuid', strtolower($uuid))->firstOrFail();
    }

    public function draft(string $uuid): JournalEntry
    {
        $entry = $this->entry($uuid);

        return $entry->status === EntryStatus::Draft ? $entry : throw LedgerRefusal::of(LedgerRefusal::ENTRY_IS_FINAL, 'entry');
    }

    public function journal(string $uuid): Journal
    {
        $this->administration();

        return Journal::query()->where('uuid', strtolower($uuid))->firstOrFail();
    }
}

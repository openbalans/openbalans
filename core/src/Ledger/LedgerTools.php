<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger;

use Openbalans\Core\Ledger\Actions\Accounts\ListAccounts;
use Openbalans\Core\Ledger\Actions\Entries\DeleteDraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\GetEntry;
use Openbalans\Core\Ledger\Actions\Entries\ListEntries;
use Openbalans\Core\Ledger\Actions\Entries\UpdateDraftEntry;
use Openbalans\Core\Ledger\Actions\Journals\ListJournals;

/** The actions of the ledger that an agent can call as tools (AI-3). Whether it may, is asked for every agent. */
final class LedgerTools
{
    public const array ACTIONS = [
        ListAccounts::class, ListJournals::class, ListEntries::class, GetEntry::class, DraftEntry::class, UpdateDraftEntry::class, DeleteDraftEntry::class,
    ];
}

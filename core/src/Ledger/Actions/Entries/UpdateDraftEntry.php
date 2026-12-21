<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\Entries\Drafts;
use Openbalans\Core\Ledger\Entries\EntryChanges;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\JournalEntry;

/** @implements Action<UpdateDraftEntryInput, EntryOutput> */
#[Operation('entries.update_draft', Permission::Propose)]
final readonly class UpdateDraftEntry implements Action
{
    public function __construct(private LedgerLock $ledger, private Drafts $drafts) {}

    protected function handle(UpdateDraftEntryInput $input, Changes $changes): EntryOutput
    {
        $old = $this->logged($this->ledger->draft($input->entry));
        $entry = $this->drafts->update($input);
        EntryChanges::log($changes, $entry, $old, $this->logged($entry));

        return EntryOutput::of($entry);
    }

    /**
     * With the proposer, so the log shows when an AI took over a draft (AUD-1).
     *
     * @return array<string, string|null>
     */
    private function logged(JournalEntry $entry): array
    {
        return [...EntryChanges::describe($entry), 'proposed_by' => $entry->proposed_by, 'on_behalf_of' => $entry->on_behalf_of];
    }
}

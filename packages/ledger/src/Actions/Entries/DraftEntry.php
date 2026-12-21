<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Entries;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\Entries\Drafts;
use Openbalans\Ledger\Entries\EntryChanges;

/**
 * Proposes an entry. A source that was offered before gives the entry that is already there.
 *
 * @implements Action<DraftEntryInput, EntryOutput>
 */
#[Operation('entries.draft', Permission::Propose)]
final readonly class DraftEntry implements Action
{
    public function __construct(private Drafts $drafts) {}

    protected function handle(DraftEntryInput $input, Changes $changes): EntryOutput
    {
        $entry = $this->drafts->create($input);
        $values = EntryChanges::describe($entry);
        EntryChanges::log($changes, $entry, $entry->wasRecentlyCreated ? [] : $values, $values);

        return EntryOutput::of($entry);
    }
}

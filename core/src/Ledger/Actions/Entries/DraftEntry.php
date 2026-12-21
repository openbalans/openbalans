<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\Entries\Drafts;
use Openbalans\Core\Ledger\Entries\EntryChanges;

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

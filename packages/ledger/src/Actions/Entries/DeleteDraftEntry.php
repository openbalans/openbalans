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
 * A draft has no number, so nothing is missing afterwards. The log keeps what it held.
 *
 * @implements Action<EntryInput, EntryOutput>
 */
#[Operation('entries.delete_draft', Permission::Propose)]
final readonly class DeleteDraftEntry implements Action
{
    public function __construct(private Drafts $drafts) {}

    protected function handle(EntryInput $input, Changes $changes): EntryOutput
    {
        $entry = $this->drafts->delete($input->entry);
        EntryChanges::log($changes, $entry, EntryChanges::describe($entry), []);

        return EntryOutput::of($entry);
    }
}

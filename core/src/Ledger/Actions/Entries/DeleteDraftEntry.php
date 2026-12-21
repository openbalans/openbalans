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

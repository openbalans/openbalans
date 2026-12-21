<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\Entries\Posting;

/**
 * Makes a draft final, by a person on the screen only, and only as that person saw it (AI-1, MCP-3). After this only a
 * reversing entry corrects it (LED-2). Sent again with the same fingerprint, it gives the same answer (API-3).
 *
 * @implements Action<PostEntryInput, EntryOutput>
 */
#[Operation('entries.post', Permission::Post, needsConfirmation: true)]
final readonly class PostEntry implements Action
{
    public function __construct(private Posting $posting) {}

    protected function handle(PostEntryInput $input, Changes $changes): EntryOutput
    {
        $entry = $this->posting->post($input->entry, $input->seen);
        $changes->of('journal_entry', $entry->uuid);

        if ($entry->wasChanged('status')) {
            $changes->changed('status', EntryStatus::Draft->value, $entry->status->value)->changed('number', null, $entry->displayNumber());
        } else {
            $changes->repeats();
        }

        return EntryOutput::of($entry);
    }
}

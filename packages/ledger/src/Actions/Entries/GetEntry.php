<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Entries;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\Models\JournalEntry;

use function strtolower;

/** @implements Action<EntryInput, EntryOutput> */
#[Operation('entries.view', Permission::Read)]
final readonly class GetEntry implements Action
{
    protected function handle(EntryInput $input, Changes $changes): EntryOutput
    {
        $entry = JournalEntry::query()->with(JournalEntry::DETAILS)->where('uuid', strtolower($input->entry))->firstOrFail();
        $changes->of('journal_entry', $entry->uuid);

        return EntryOutput::of($entry);
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\Models\JournalEntry;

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

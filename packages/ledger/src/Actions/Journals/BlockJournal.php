<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Journals;

use Illuminate\Support\Facades\Date;
use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\LedgerLock;

/**
 * No new final entries in this journal. What is there stays.
 *
 * @implements Action<JournalInput, JournalOutput>
 */
#[Operation('journals.block', Permission::Manage)]
final readonly class BlockJournal implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(JournalInput $input, Changes $changes): JournalOutput
    {
        $journal = $this->ledger->journal($input->journal);
        $changes->of('journal', $journal->uuid)->changed('blocked', $journal->blocked_at !== null, true);
        $journal->update(['blocked_at' => $journal->blocked_at ?? Date::now()]);

        return JournalOutput::of($journal);
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Journals;

use Illuminate\Support\Facades\Date;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\LedgerLock;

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

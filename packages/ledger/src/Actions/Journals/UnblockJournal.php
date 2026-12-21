<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Journals;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\JournalRules;
use Openbalans\Ledger\LedgerLock;

/**
 * Opens a blocked journal again, when no other took its place and its account is open.
 *
 * @implements Action<JournalInput, JournalOutput>
 */
#[Operation('journals.unblock', Permission::Manage)]
final readonly class UnblockJournal implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(JournalInput $input, Changes $changes): JournalOutput
    {
        $journal = $this->ledger->journal($input->journal);

        if ($journal->blocked_at !== null) {
            JournalRules::check($journal->type, $journal->offsetAccount, $journal->fixed_currency, 'journal', 'journal', 'journal');
        }

        $changes->of('journal', $journal->uuid)->changed('blocked', $journal->blocked_at !== null, false);
        $journal->update(['blocked_at' => null]);

        return JournalOutput::of($journal);
    }
}

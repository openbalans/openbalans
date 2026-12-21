<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Journals;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\JournalRules;
use Openbalans\Core\Ledger\LedgerLock;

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

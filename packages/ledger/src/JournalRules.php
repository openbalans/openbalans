<?php

declare(strict_types=1);

namespace Openbalans\Ledger;

use Openbalans\Ledger\Actions\Journals\JournalType;
use Openbalans\Ledger\Actions\LedgerRefusal;
use Openbalans\Ledger\Models\Account;
use Openbalans\Ledger\Models\Journal;

/** What holds when a journal is opened or an account is blocked. Call it with the administration locked. */
final class JournalRules
{
    /** The field names are those of the input, for the refusal. */
    public static function check(JournalType $type, ?Account $account, string $typeField, string $accountField): void
    {
        if ($type === JournalType::Opening && Journal::query()->where('type', $type)->whereNull('blocked_at')->exists()) {
            throw LedgerRefusal::of(LedgerRefusal::OPENING_JOURNAL_EXISTS, $typeField);
        }

        if (! $account instanceof Account) {
            return;
        }

        if ($account->blocked_at !== null) {
            throw LedgerRefusal::of(LedgerRefusal::ACCOUNT_BLOCKED, $accountField);
        }

        self::refuseOpenJournal($account, $accountField);
    }

    public static function refuseOpenJournal(Account $account, string $field): void
    {
        if (Journal::query()->where('offset_account_id', $account->id)->whereNull('blocked_at')->exists()) {
            throw LedgerRefusal::of(LedgerRefusal::ACCOUNT_HAS_JOURNAL, $field);
        }
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger;

use Illuminate\Database\Eloquent\Builder;
use Openbalans\Core\Ledger\Actions\Journals\JournalType;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\Journal;

use function array_any;

/** What holds when a journal is opened or an account is blocked. Call it with the administration locked. */
final class JournalRules
{
    /** The field names are those of the input, for the refusal. */
    public static function check(JournalType $type, ?Account $account, ?string $currency, string $typeField, string $accountField, string $currencyField): void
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

        if (array_any(self::currencies([$account->id])[$account->id] ?? [], fn (string $other): bool => $other !== $currency)) {
            throw LedgerRefusal::of(LedgerRefusal::ACCOUNT_HAS_OTHER_CURRENCY, $currencyField);
        }
    }

    /**
     * The currency in which a bank or cash account is kept: that of its open journal and of every journal with entries.
     *
     * @param  iterable<int>  $accounts
     * @return array<int, list<string>> per account, empty for other accounts
     */
    public static function currencies(iterable $accounts): array
    {
        $currencies = [];
        $journals = Journal::query()->whereIn('offset_account_id', $accounts)
            ->where(fn (Builder $query) => $query->whereNull('blocked_at')->orWhereHas('entries'))->get();

        foreach ($journals as $journal) {
            $currencies[(int) $journal->offset_account_id][] = (string) $journal->fixed_currency;
        }

        return $currencies;
    }

    public static function refuseOpenJournal(Account $account, string $field): void
    {
        if (Journal::query()->where('offset_account_id', $account->id)->whereNull('blocked_at')->exists()) {
            throw LedgerRefusal::of(LedgerRefusal::ACCOUNT_HAS_JOURNAL, $field);
        }
    }
}

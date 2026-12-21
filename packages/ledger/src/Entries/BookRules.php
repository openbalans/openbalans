<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Entries;

use Illuminate\Support\Collection;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Ledger\Actions\Journals\JournalType;
use Openbalans\Ledger\Actions\LedgerRefusal;
use Openbalans\Ledger\Day;
use Openbalans\Ledger\JournalRules;
use Openbalans\Ledger\Models\AccountRgsMapping;
use Openbalans\Ledger\Models\Journal;
use Openbalans\Ledger\Models\JournalLine;
use Openbalans\Ledger\Models\Period;

use function array_any;

/** Whether an entry fits the books of this moment (LED-8). Call it with the administration locked. */
final class BookRules
{
    public static function openPeriod(string $date): Period
    {
        if (! Day::exists($date)) {
            throw new Refused(Refused::INVALID_INPUT, ['entryDate' => 'invalid']);
        }

        $period = Period::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->first()
            ?? throw LedgerRefusal::of(LedgerRefusal::NO_FISCAL_YEAR, 'entryDate');

        return $period->closed_at === null ? $period : throw LedgerRefusal::of(LedgerRefusal::PERIOD_CLOSED, 'entryDate');
    }

    public static function checkJournal(Journal $journal): void
    {
        if ($journal->blocked_at !== null) {
            throw LedgerRefusal::of(LedgerRefusal::JOURNAL_BLOCKED, 'journal');
        }

        if ($journal->type === JournalType::Opening) {
            throw LedgerRefusal::of(LedgerRefusal::JOURNAL_ONLY_FOR_OPENING, 'journal');
        }
    }

    /** @param  Collection<int, JournalLine>  $lines  each with its account */
    public static function checkLines(Collection $lines): void
    {
        $margin = new RateMargin($lines);
        $currencies = JournalRules::currencies($lines->map(fn (JournalLine $line): int => $line->account_id)->unique());

        foreach ($lines->values() as $index => $line) {
            $field = "lines.{$index}";

            if ($line->account->blocked_at !== null) {
                throw LedgerRefusal::of(LedgerRefusal::ACCOUNT_BLOCKED, "{$field}.account");
            }

            // An empty code is no code, and the database refuses it too, but without the field (API-4).
            if ($line->account->rgsMappings->every(fn (AccountRgsMapping $mapping): bool => $mapping->rgs_code === '')) {
                throw LedgerRefusal::of(LedgerRefusal::ACCOUNT_WITHOUT_RGS_CODE, "{$field}.account");
            }

            LineRules::check($line, $field, $margin);

            if (array_any($currencies[$line->account_id] ?? [], fn (string $currency): bool => $currency !== $line->currency)) {
                throw LedgerRefusal::of(LedgerRefusal::CURRENCY_DOES_NOT_FIT_JOURNAL, "{$field}.currency");
            }
        }
    }
}

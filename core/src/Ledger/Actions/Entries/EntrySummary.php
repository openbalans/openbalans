<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Contracts\Money\Decimal;
use Openbalans\Core\Ledger\Entries\BalanceRules;
use Openbalans\Core\Ledger\Models\JournalEntry;

final readonly class EntrySummary implements Output
{
    /**
     * @param  string|null  $proposedBy  only when AI made or changed it
     * @param  string  $debitTotal  every debit line together, in the base currency and its minor units like the amounts of
     *                              LineOutput, over all currencies of the entry; as text, because large lines together do not
     *                              fit an integer. For an entry out of balance, the credit side differs.
     * @param  bool  $balanced  whether the lines meet what posting asks of them together (LED-1); always for a final entry
     */
    public function __construct(
        public string $id,
        public EntryStatus $status,
        public ?string $number,
        public string $journal,
        public string $entryDate,
        public string $description,
        public ?string $proposedBy,
        public string $debitTotal,
        public string $baseCurrency,
        public int $baseExponent,
        public bool $balanced,
    ) {}

    public static function of(JournalEntry $entry, Currency $base): self
    {
        $total = Decimal::of(0);

        foreach ($entry->lines as $line) {
            $total = $line->base_amount > 0 ? $total->plus(Decimal::of($line->base_amount)) : $total;
        }

        return new self(
            $entry->uuid, $entry->status, $entry->displayNumber(), $entry->journal->uuid, $entry->entry_date, $entry->description, $entry->proposed_by, (string) $total,
            $base->code, $base->minorUnitDigits, BalanceRules::refusal(BalanceRules::lines($entry->lines)) === null,
        );
    }
}

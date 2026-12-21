<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Illuminate\Support\Collection;
use Openbalans\Core\Contracts\Money\Decimal;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Models\JournalLine;

use function count;

/** What holds for the lines together, once the entry is posted (LED-1). */
final class BalanceRules
{
    /** Exchanging one currency for another runs through this account, which ends at zero in euro in the same entry. */
    private const string CURRENCY_EXCHANGE = '1190';

    /** @param  Collection<int, JournalLine>  $lines */
    public static function check(Collection $lines): void
    {
        $refusal = match (true) {
            count($lines) < 2 => LedgerRefusal::TOO_FEW_LINES,
            $lines->groupBy('currency')->contains(fn (Collection $group): bool => ! self::isZero($group, 'amount') || ! self::isZero($group, 'base_amount')) => LedgerRefusal::ENTRY_NOT_BALANCED,
            ! self::isZero($lines->filter(fn (JournalLine $line): bool => $line->account->code === self::CURRENCY_EXCHANGE), 'base_amount') => LedgerRefusal::CURRENCY_EXCHANGE_NOT_ZERO,
            default => null,
        };

        if ($refusal !== null) {
            throw LedgerRefusal::of($refusal, 'lines');
        }
    }

    /**
     * Exact, because the total of large amounts does not fit in an integer.
     *
     * @param  Collection<int, JournalLine>  $lines
     * @param  'amount'|'base_amount'  $column
     */
    private static function isZero(Collection $lines, string $column): bool
    {
        $total = Decimal::of(0);

        foreach ($lines as $line) {
            $total = $total->plus(Decimal::of($line->{$column}));
        }

        return $total->compareTo(Decimal::of(0)) === 0;
    }
}

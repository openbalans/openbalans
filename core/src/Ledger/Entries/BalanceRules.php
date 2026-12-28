<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Illuminate\Support\Collection;
use Openbalans\Core\Contracts\Money\Decimal;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Models\JournalLine;

use function array_filter;
use function array_values;
use function count;

/**
 * What holds for the lines together, once the entry is posted (LED-1). The screen asks the same before it offers to post.
 *
 * @phpstan-type Line array{currency: string, amount: int, base: int, account: string}
 */
final class BalanceRules
{
    /** Exchanging one currency for another runs through this account, which ends at zero in euro in the same entry. */
    private const string CURRENCY_EXCHANGE = '1190';

    /** @param  Collection<int, JournalLine>  $lines */
    public static function check(Collection $lines): void
    {
        $refusal = self::refusal(self::lines($lines));

        if ($refusal !== null) {
            throw LedgerRefusal::of($refusal, 'lines');
        }
    }

    /**
     * @param  Collection<int, JournalLine>  $lines
     * @return list<Line>
     */
    public static function lines(Collection $lines): array
    {
        return array_values($lines->map(fn (JournalLine $line): array => [
            'currency' => $line->currency, 'amount' => $line->amount, 'base' => $line->base_amount, 'account' => $line->account->code,
        ])->all());
    }

    /**
     * @param  list<Line>  $lines  with the code of the account
     * @return string|null the code of the first rule that the lines break
     */
    public static function refusal(array $lines): ?string
    {
        $groups = [];

        foreach ($lines as $line) {
            $groups[$line['currency']][] = $line;
        }

        $exchange = array_values(array_filter($lines, fn (array $line): bool => $line['account'] === self::CURRENCY_EXCHANGE));

        return match (true) {
            count($lines) < 2 => LedgerRefusal::TOO_FEW_LINES,
            array_any($groups, fn (array $group): bool => ! self::isZero($group, 'amount') || ! self::isZero($group, 'base')) => LedgerRefusal::ENTRY_NOT_BALANCED,
            ! self::isZero($exchange, 'base') => LedgerRefusal::CURRENCY_EXCHANGE_NOT_ZERO,
            default => null,
        };
    }

    /**
     * Exact, because the total of large amounts does not fit in an integer.
     *
     * @param  list<Line>  $lines
     * @param  'amount'|'base'  $column
     */
    private static function isZero(array $lines, string $column): bool
    {
        $total = Decimal::of(0);

        foreach ($lines as $line) {
            $total = $total->plus(Decimal::of($line[$column]));
        }

        return $total->compareTo(Decimal::of(0)) === 0;
    }
}

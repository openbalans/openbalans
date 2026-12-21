<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Openbalans\Core\Contracts\Money\Decimal;
use Openbalans\Core\Ledger\Actions\Entries\RateBasis;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Day;
use Openbalans\Core\Ledger\Models\JournalLine;

use function array_filter;
use function count;
use function preg_match;

/** The rate of a line, with its basis, date and source (LED-4). */
final class RateRules
{
    /** The decimals of the base currency. Only the euro for now, see FiscalYears. */
    private const int BASE_DIGITS = 2;

    /** @return array{string, string}|null the refusal and the field */
    public static function problem(JournalLine $line, RateMargin $margin): ?array
    {
        $parts = count(array_filter([$line->rate, $line->rate_basis, $line->rate_date, $line->rate_source], fn (mixed $part): bool => $part !== null));

        return match (true) {
            $line->currency === 'EUR' => $parts === 0 ? null : [LedgerRefusal::RATE_NOT_ALLOWED, 'rate'],
            $parts === 0 && $line->amount === 0 => null,
            $parts < 4 => [LedgerRefusal::RATE_INCOMPLETE, 'rate'],
            // As many digits as the column holds, and not zero.
            preg_match('/^(?=.*[1-9])\d{1,12}(\.\d{1,12})?$/D', (string) $line->rate) !== 1 => [LedgerRefusal::RATE_INVALID, 'rate'],
            ! Day::exists((string) $line->rate_date) => [LedgerRefusal::RATE_INVALID, 'rateDate'],
            $line->amount !== 0 && ! $margin->allows($line) => [LedgerRefusal::BASE_AMOUNT_DOES_NOT_FIT_RATE, 'baseAmount'],
            default => null,
        };
    }

    /**
     * B8 rounds the total and the VAT lines exactly and gives the rest by largest remainder, so every line is rounded down
     * or up. With mixed signs the remainder can be larger than the lines can take, so one line per currency may take what
     * the other roundings leave: at most half a cent for each of them. Without account roles the core cannot tell which
     * line is the total, so it checks the bound that every B8 result meets. Exact rounding of the total waits for those roles.
     *
     * @param  int  $lines  with an amount in this currency in the entry
     */
    public static function fit(JournalLine $line, int $lines): RateFit
    {
        [$twice, $unit] = self::distance($line);
        // In half cents times the unit: below 2 is less than a cent, and with two lines one of them is the total.
        $isRounded = $lines <= 2 ? $twice->compareTo($unit) <= 0 : $twice->compareTo($unit->times(Decimal::of(2))) < 0;

        return match (true) {
            $isRounded => RateFit::Rounded,
            $twice->compareTo($unit->times(Decimal::of($lines - 1))) <= 0 => RateFit::TakesRest,
            default => RateFit::DoesNotFit,
        };
    }

    /**
     * Twice the distance between the base amount and the amount times the rate, and the unit it is in. Both sides are
     * multiplied by the rate, because a quotient may never end.
     *
     * @return array{Decimal, Decimal}
     */
    private static function distance(JournalLine $line): array
    {
        $rate = Decimal::of((string) $line->rate);
        $amount = Decimal::of($line->amount)->shift(self::BASE_DIGITS - $line->currency_exponent);
        $base = Decimal::of($line->base_amount);
        [$exact, $stored, $unit] = $line->rate_basis === RateBasis::BasePerForeign
            ? [$amount->times($rate), $base, Decimal::of(1)]
            : [$amount, $base->times($rate), $rate];
        $twice = $exact->plus($stored->times(Decimal::of(-1)))->times(Decimal::of(2));

        return [$twice->compareTo(Decimal::of(0)) < 0 ? $twice->times(Decimal::of(-1)) : $twice, $unit];
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use InvalidArgumentException;
use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Models\JournalLine;

/** What holds for a line on its own (LED-1, LED-3, LED-4). */
final class LineRules
{
    public static function check(JournalLine $line, string $field, RateMargin $margin): void
    {
        $problem = self::currency($line) ?? self::amounts($line) ?? RateRules::problem($line, $margin);

        if ($problem !== null) {
            throw LedgerRefusal::of($problem[0], "{$field}.{$problem[1]}");
        }
    }

    public static function currencyOf(string $code, string $field): Currency
    {
        try {
            return Currency::of($code);
        } catch (InvalidArgumentException) {
            throw LedgerRefusal::of(LedgerRefusal::CURRENCY_UNKNOWN, $field);
        }
    }

    /** @return array{string, string}|null */
    private static function currency(JournalLine $line): ?array
    {
        return self::currencyOf($line->currency, 'currency')->minorUnitDigits === $line->currency_exponent
            ? null
            : [LedgerRefusal::CURRENCY_EXPONENT_DIFFERS, 'currency'];
    }

    /** @return array{string, string}|null */
    private static function amounts(JournalLine $line): ?array
    {
        return match (true) {
            $line->amount === 0 && $line->base_amount === 0 => [LedgerRefusal::LINE_WITHOUT_AMOUNT, 'amount'],
            // The lowest number has no opposite, so this line could never be reversed.
            $line->amount === PHP_INT_MIN => [LedgerRefusal::AMOUNT_TOO_LARGE, 'amount'],
            $line->base_amount === PHP_INT_MIN => [LedgerRefusal::AMOUNT_TOO_LARGE, 'baseAmount'],
            $line->line_kind->hasAmount() !== ($line->amount !== 0) => [LedgerRefusal::AMOUNT_DOES_NOT_FIT_LINE_KIND, 'amount'],
            $line->currency === 'EUR' && $line->amount !== $line->base_amount => [LedgerRefusal::BASE_AMOUNT_DIFFERS, 'baseAmount'],
            ($line->amount <=> 0) === -($line->base_amount <=> 0) && $line->amount !== 0 => [LedgerRefusal::BASE_AMOUNT_HAS_OTHER_SIGN, 'baseAmount'],
            default => null,
        };
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Ui;

use InvalidArgumentException;

/** Whole minor units as a person reads them, without floating point (LED-3, LED-4). */
final class AmountText
{
    private const string MINUS = "\u{2212}";

    private const string SPACE = "\u{00A0}";

    /** @var array<string, string> */
    private const array SYMBOLS = ['EUR' => '€'];

    /**
     * Such as "€ 1.234,56" in Dutch and "€1,234.56" in English, with a minus sign before a negative amount (DS-5).
     *
     * @param  int|string  $minorUnits  as text when it may not fit an integer
     */
    public static function of(int|string $minorUnits, int $exponent, string $currency, string $locale): string
    {
        $isDutch = self::isDutch($locale);
        $symbol = self::SYMBOLS[$currency] ?? $currency.self::SPACE;
        $text = (string) $minorUnits;
        $number = self::number(ltrim($text, '-'), $exponent, $locale);
        $amount = $isDutch && isset(self::SYMBOLS[$currency]) ? $symbol.self::SPACE.$number : $symbol.$number;

        return str_starts_with($text, '-') && trim($text, '-0') !== '' ? self::MINUS.($isDutch ? self::SPACE : '').$amount : $amount;
    }

    /** Without currency and sign, such as "1.234,56", for columns that name the currency in their heading. */
    public static function number(int|string $minorUnits, int $exponent, string $locale): string
    {
        $digits = ltrim((string) $minorUnits, '-');

        if (preg_match('/^\d+$/D', $digits) !== 1 || $exponent < 0) {
            throw new InvalidArgumentException('An amount is a whole number of minor units.');
        }

        $digits = str_pad(ltrim($digits, '0'), $exponent + 1, '0', STR_PAD_LEFT);
        [$thousands, $decimal] = self::isDutch($locale) ? ['.', ','] : [',', '.'];
        $whole = substr($digits, 0, strlen($digits) - $exponent);
        $grouped = strrev(implode($thousands, str_split(strrev($whole), 3)));

        return $exponent === 0 ? $grouped : $grouped.$decimal.substr($digits, -$exponent);
    }

    private static function isDutch(string $locale): bool
    {
        return str_starts_with($locale, 'nl');
    }
}

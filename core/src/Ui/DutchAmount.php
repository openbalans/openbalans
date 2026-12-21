<?php

declare(strict_types=1);

namespace Openbalans\Core\Ui;

final class DutchAmount
{
    /**
     * Reads an amount with two decimals, such as euros, in Dutch notation (1.234,56) or as a plain decimal (1234.56).
     * Keep equal to resources/js/amount.js in this package.
     */
    public static function toCents(string $text): ?int
    {
        $text = mb_trim($text);

        if (preg_match('/^(-?)(\d+)\.(\d{2})$/D', $text, $match) !== 1
            && preg_match('/^(-?)(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/D', $text, $match) !== 1) {
            return null;
        }

        $whole = ltrim(str_replace('.', '', $match[2]), '0');
        $cents = str_pad($match[3] ?? '', 2, '0');

        // Seventeen digits fit in a 64-bit integer.
        return strlen($whole) > 15 ? null : (int) ($match[1].$whole.$cents);
    }
}

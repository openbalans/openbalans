<?php

declare(strict_types=1);

use Openbalans\Core\Ui\AmountText;

// A space here is a non-breaking one in the result, so a sign and its figure never part.
it('writes minor units as a person reads them, in Dutch and English (LED-3, DS-5)', function (int|string $minor, int $exponent, string $currency, string $dutch, string $english): void {
    $dutch = str_replace(' ', "\u{a0}", $dutch);
    $english = str_replace(' ', "\u{a0}", $english);

    expect(AmountText::of($minor, $exponent, $currency, 'nl'))->toBe($dutch)
        ->and(AmountText::of($minor, $exponent, $currency, 'en'))->toBe($english);
})->with([
    'cents' => [9, 2, 'EUR', '€ 0,09', '€0.09'],
    'thousands' => [181745, 2, 'EUR', '€ 1.817,45', '€1,817.45'],
    'negative' => [-42350, 2, 'EUR', "\u{2212} € 423,50", "\u{2212}€423.50"],
    'zero' => [0, 2, 'EUR', '€ 0,00', '€0.00'],
    'minus zero' => ['-0', 2, 'EUR', '€ 0,00', '€0.00'],
    'beyond an integer' => ['18446744073709551614', 2, 'EUR', '€ 184.467.440.737.095.516,14', '€184,467,440,737,095,516.14'],
    'no decimals' => [1234567, 0, 'JPY', 'JPY 1.234.567', 'JPY 1,234,567'],
    'three decimals' => [1005, 3, 'KWD', 'KWD 1,005', 'KWD 1.005'],
]);

it('writes a number without currency for a column', function (): void {
    expect(AmountText::number(-1000000, 2, 'nl'))->toBe('10.000,00')
        ->and(AmountText::number('100', 2, 'en'))->toBe('1.00')
        ->and(AmountText::number(5, 2, 'nl'))->toBe('0,05');
});

it('refuses anything but whole minor units', function (string $minor, int $exponent): void {
    expect(fn (): string => AmountText::number($minor, $exponent, 'nl'))->toThrow(InvalidArgumentException::class);
})->with([['1.5', 2], ['', 2], ['1e3', 2], ['12', -1]]);

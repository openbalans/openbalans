<?php

declare(strict_types=1);

use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Contracts\Money\Decimal;
use Openbalans\Core\Contracts\Money\ExchangeRate;
use Openbalans\Core\Contracts\Money\Money;

$rate = fn (string $unit, string $quoted, string $rate): ExchangeRate => new ExchangeRate(Currency::of($unit), Currency::of($quoted), Decimal::of($rate));
$mode = RoundingMode::HalfAwayFromZero;

// Every rate is quoted as the ECB does: 1 EUR = so many units of the other currency.
it('divides by the quoted rate and rounds once', function (string $text, string $currency, string $quote, string $expected) use ($rate, $mode): void {
    $euros = $rate('EUR', $currency, $quote)->convert(Money::parse($text, Currency::of($currency)), $mode);

    expect($euros)->toEqual(Money::parse($expected, Currency::of('EUR')));
})->with([
    'not the same as inverting the rate first' => ['100.05', 'USD', '1.2000', '83.38'],
    'credit' => ['-100.05', 'USD', '1.2000', '-83.38'],
    'sale with VAT, debtor' => ['1210.00', 'USD', '1.0704', '1130.42'],
    'sale with VAT, VAT' => ['210.00', 'USD', '1.0704', '196.19'],
    'export' => ['1000.00', 'USD', '1.0700', '934.58'],
    'receipt at another rate' => ['1000.00', 'USD', '1.0810', '925.07'],
    'purchase in yen' => ['150000', 'JPY', '172.87', '867.70'],
    'revaluation in yen' => ['150000', 'JPY', '175.20', '856.16'],
    'partial payment' => ['300.00', 'USD', '1.0550', '284.36'],
    'service from the United States' => ['1000.00', 'USD', '1.1520', '868.06'],
    'three digits' => ['1.234', 'KWD', '0.3345', '3.69'],
]);

it('multiplies by the quoted rate in the other direction', function (string $text, string $currency, string $quote, string $expected) use ($rate, $mode): void {
    $converted = $rate('EUR', $currency, $quote)->convert(Money::parse($text, Currency::of('EUR')), $mode);

    expect($converted)->toEqual(Money::parse($expected, Currency::of($currency)));
})->with([
    ['100.00', 'USD', '1.0875', '108.75'],
    ['10.00', 'JPY', '163.25', '1633'],
    ['-10.00', 'JPY', '163.25', '-1633'],
    ['10.00', 'KWD', '0.3345', '3.345'],
]);

it('converts with a rate quoted in euros per dinar', function () use ($rate, $mode): void {
    $euros = $rate('KWD', 'EUR', '3.0450')->convert(Money::parse('125.500', Currency::of('KWD')), $mode);

    expect($euros)->toEqual(Money::parse('382.15', Currency::of('EUR')));
});

it('converts the total first and leaves revenue as the remainder', function () use ($rate, $mode): void {
    $usd = Currency::of('USD');
    $ecb = $rate('EUR', 'USD', '1.0875');
    $debtors = $ecb->convert(Money::parse('2838.26', $usd), $mode);
    $vat = $ecb->convert(Money::parse('492.59', $usd), $mode);

    expect($debtors->toDecimalString())->toBe('2609.89')
        ->and($vat->toDecimalString())->toBe('452.96')
        ->and($debtors->minus($vat)->toDecimalString())->toBe('2156.93');
});

it('spreads a converted total over the lines', function () use ($rate, $mode): void {
    $total = $rate('EUR', 'USD', '1.0704')->convert(Money::parse('100.00', Currency::of('USD')), $mode);
    $lines = array_map(fn (Money $line): string => $line->toDecimalString(), $total->allocate([3333, 3333, 3334]));

    expect($total->toDecimalString())->toBe('93.42')
        ->and($lines)->toBe(['31.14', '31.14', '31.14']);
});

it('refuses an amount in any other currency', function (Currency $currency) use ($rate, $mode): void {
    expect(fn (): Money => $rate('EUR', 'USD', '1.0875')->convert(new Money(100, $currency), $mode))
        ->toThrow(InvalidArgumentException::class, 'not in a currency of this exchange rate');
})->with([
    'other code' => [fn (): Currency => Currency::of('GBP')],
    'other digits' => [fn (): Currency => Currency::fromStorage('USD', 3)],
]);

it('refuses a rate that is not positive', function (string $value) use ($rate): void {
    expect(fn (): ExchangeRate => $rate('EUR', 'USD', $value))->toThrow(InvalidArgumentException::class, 'must be positive');
})->with(['0', '0.00', '-1.1']);

it('refuses a rate between a currency and itself', function () use ($rate): void {
    expect(fn (): ExchangeRate => $rate('EUR', 'EUR', '1'))->toThrow(InvalidArgumentException::class, 'two different currencies');
});

it('throws instead of overflowing', function () use ($rate, $mode): void {
    expect(fn (): Money => $rate('EUR', 'KWD', '1')->convert(new Money(PHP_INT_MAX, Currency::of('EUR')), $mode))
        ->toThrow(OverflowException::class);
});

it('keeps the rate in JSON', function () use ($rate): void {
    expect(json_encode($rate('EUR', 'USD', '1.0870')))->toBe(
        '{"unit":{"code":"EUR","minorUnitDigits":2},"quoted":{"code":"USD","minorUnitDigits":2},"rate":"1.0870"}',
    );
});

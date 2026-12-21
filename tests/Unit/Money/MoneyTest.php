<?php

declare(strict_types=1);

use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Contracts\Money\Decimal;
use Openbalans\Core\Contracts\Money\Money;

$eur = fn (int $amount): Money => new Money($amount, Currency::of('EUR'));
$usd = fn (int $amount): Money => new Money($amount, Currency::of('USD'));
$amounts = fn (array $parts): array => array_map(fn (Money $part): int => $part->amount, $parts);

it('adds, subtracts and negates (LED-3)', function () use ($eur): void {
    expect($eur(150)->plus($eur(-25)))->toEqual($eur(125))
        ->and($eur(150)->minus($eur(200)))->toEqual($eur(-50))
        ->and($eur(150)->negated())->toEqual($eur(-150))
        ->and($eur(0)->negated())->toEqual($eur(0));
});

it('compares', function () use ($eur): void {
    expect($eur(1)->compareTo($eur(2)))->toBe(-1)
        ->and($eur(2)->compareTo($eur(2)))->toBe(0)
        ->and($eur(3)->compareTo($eur(2)))->toBe(1);
});

it('knows its sign', function (int $amount, bool $negative, bool $zero, bool $positive) use ($eur): void {
    expect($eur($amount)->isNegative())->toBe($negative)
        ->and($eur($amount)->isZero())->toBe($zero)
        ->and($eur($amount)->isPositive())->toBe($positive);
})->with([
    [-1, true, false, false],
    [0, false, true, false],
    [1, false, false, true],
]);

it('sums a list', function () use ($eur): void {
    expect(Money::sum([$eur(100), $eur(-30), $eur(5)], Currency::of('EUR')))->toEqual($eur(75))
        ->and(Money::sum([], Currency::of('EUR')))->toEqual($eur(0))
        ->and(Money::sum([$eur(PHP_INT_MAX), $eur(1), $eur(-1)], Currency::of('EUR')))->toEqual($eur(PHP_INT_MAX))
        ->and(Money::sum([$eur(PHP_INT_MIN), $eur(-1), $eur(-1), $eur(2)], Currency::of('EUR')))->toEqual($eur(PHP_INT_MIN));
});

it('refuses to mix currencies (LED-3)', function (Closure $operation): void {
    expect($operation)->toThrow(InvalidArgumentException::class, 'different currencies');
})->with([
    'plus' => [fn (): Money => $eur(1)->plus($usd(1))],
    'minus' => [fn (): Money => $eur(1)->minus($usd(1))],
    'compareTo' => [fn (): int => $eur(1)->compareTo($usd(1))],
    'sum' => [fn (): Money => Money::sum([$eur(1), $usd(1)], Currency::of('EUR'))],
    'other digits' => [fn (): Money => $eur(1)->plus(new Money(1, Currency::fromStorage('EUR', 3)))],
]);

it('throws instead of overflowing', function (Closure $operation): void {
    expect($operation)->toThrow(OverflowException::class);
})->with([
    'plus' => [fn (): Money => $eur(PHP_INT_MAX)->plus($eur(1))],
    'plus, negative' => [fn (): Money => $eur(PHP_INT_MIN)->plus($eur(-1))],
    'minus' => [fn (): Money => $eur(PHP_INT_MIN)->minus($eur(1))],
    'minus the smallest amount' => [fn (): Money => $eur(0)->minus($eur(PHP_INT_MIN))],
    'negated' => [fn (): Money => $eur(PHP_INT_MIN)->negated()],
    'sum' => [fn (): Money => Money::sum([$eur(PHP_INT_MAX), $eur(1)], Currency::of('EUR'))],
    'times' => [fn (): Money => $eur(PHP_INT_MAX)->times(Decimal::of('1.1'), RoundingMode::HalfAwayFromZero)],
    'timesFraction' => [fn (): Money => $eur(PHP_INT_MAX)->timesFraction(Decimal::of(2), Decimal::of(1), RoundingMode::HalfAwayFromZero)],
    'roundedToWholeUnits' => [fn (): Money => $eur(PHP_INT_MAX)->roundedToWholeUnits(RoundingMode::AwayFromZero)],
    'parse' => [fn (): Money => Money::parse('92233720368547758.08', Currency::of('EUR'))],
]);

it('reaches the integer boundaries', function () use ($eur): void {
    expect($eur(PHP_INT_MAX - 1)->plus($eur(1)))->toEqual($eur(PHP_INT_MAX))
        ->and($eur(PHP_INT_MIN + 1)->minus($eur(1)))->toEqual($eur(PHP_INT_MIN))
        ->and($eur(PHP_INT_MAX)->negated())->toEqual($eur(-PHP_INT_MAX));
});

it('multiplies and rounds once', function (int $amount, string $factor, RoundingMode $mode, int $expected) use ($eur): void {
    expect($eur($amount)->times(Decimal::of($factor), $mode))->toEqual($eur($expected));
})->with([
    'half up' => [250, '0.21', RoundingMode::HalfAwayFromZero, 53],
    'half down' => [250, '0.21', RoundingMode::HalfTowardsZero, 52],
    'negative half' => [-250, '0.21', RoundingMode::HalfAwayFromZero, -53],
    'unit price with more decimals' => [100, '1.00499', RoundingMode::HalfAwayFromZero, 100],
]);

it('takes a fraction and rounds once', function (int $amount, string $numerator, string $denominator, RoundingMode $mode, int $expected) use ($eur): void {
    expect($eur($amount)->timesFraction(Decimal::of($numerator), Decimal::of($denominator), $mode))->toEqual($eur($expected));
})->with([
    '20% VAT out of 1.23' => [123, '20', '120', RoundingMode::HalfAwayFromZero, 21],
    '20% VAT out of a credit of 1.23' => [-123, '20', '120', RoundingMode::HalfAwayFromZero, -21],
    '20% VAT, half towards zero' => [123, '20', '120', RoundingMode::HalfTowardsZero, 20],
    'partial payment of 300 out of 900' => [84906, '300', '900', RoundingMode::HalfAwayFromZero, 28302],
    'percentage with decimals' => [10000, '5.5', '105.5', RoundingMode::HalfAwayFromZero, 521],
]);

it('leaves the amount excluding VAT as the remainder after taking out the VAT', function () use ($eur): void {
    $including = $eur(123);
    $vat = $including->timesFraction(Decimal::of(20), Decimal::of(120), RoundingMode::HalfAwayFromZero);

    expect($including->minus($vat))->toEqual($eur(102));
});

it('rounds to whole units of the currency', function (RoundingMode $mode, array $expected) use ($eur): void {
    $rounded = array_map(
        fn (int $amount): int => $eur($amount)->roundedToWholeUnits($mode)->amount,
        [993561, -993561, 250, -250, 350, 300],
    );

    expect($rounded)->toBe($expected);
})->with([
    [RoundingMode::HalfAwayFromZero, [993600, -993600, 300, -300, 400, 300]],
    [RoundingMode::HalfTowardsZero, [993600, -993600, 200, -200, 300, 300]],
    [RoundingMode::HalfEven, [993600, -993600, 200, -200, 400, 300]],
    [RoundingMode::HalfOdd, [993600, -993600, 300, -300, 300, 300]],
    [RoundingMode::TowardsZero, [993500, -993500, 200, -200, 300, 300]],
    [RoundingMode::AwayFromZero, [993600, -993600, 300, -300, 400, 300]],
    [RoundingMode::NegativeInfinity, [993500, -993600, 200, -300, 300, 300]],
    [RoundingMode::PositiveInfinity, [993600, -993500, 300, -200, 400, 300]],
]);

it('has nothing to round without a minor unit', function (): void {
    $yen = new Money(1501, Currency::of('JPY'));

    expect($yen->roundedToWholeUnits(RoundingMode::TowardsZero))->toEqual($yen);
});

it('allocates over ratios without losing a cent', function (int $amount, array $ratios, array $expected) use ($eur, $amounts): void {
    expect($amounts($eur($amount)->allocate($ratios)))->toBe($expected);
})->with([
    'even' => [100, [1, 1], [50, 50]],
    'tie goes to the first' => [100, [1, 1, 1], [34, 33, 33]],
    'two left over' => [101, [1, 1, 1], [34, 34, 33]],
    'largest remainder goes first' => [1, [1, 99], [0, 1]],
    'largest remainder of a negative amount' => [-1, [1, 99], [0, -1]],
    'negative mirrors positive' => [-101, [1, 1, 1], [-34, -34, -33]],
    'zero ratio gets nothing' => [100, [0, 1, 1, 1], [0, 34, 33, 33]],
    'zero amount' => [0, [1, 2], [0, 0]],
    'one ratio' => [PHP_INT_MIN, [5], [PHP_INT_MIN]],
    'ratios beyond the integer range' => [10, [PHP_INT_MAX, PHP_INT_MAX], [5, 5]],
]);

it('numbers the parts from zero', function () use ($eur): void {
    expect(array_keys($eur(1)->allocate([1, 99])))->toBe([0, 1]);
});

it('refuses ratios that cannot divide an amount', function (array $ratios) use ($eur): void {
    expect(fn (): array => $eur(100)->allocate($ratios))->toThrow(InvalidArgumentException::class, 'ratio');
})->with([
    'none' => [[]],
    'only zeros' => [[0, 0]],
    'negative' => [[3, -1]],
]);

it('splits into equal parts', function () use ($eur, $amounts): void {
    expect($amounts($eur(-100)->split(3)))->toBe([-34, -33, -33])
        ->and($amounts($eur(5)->split(1)))->toBe([5])
        ->and(fn (): array => $eur(5)->split(0))->toThrow(InvalidArgumentException::class, 'out of range')
        ->and($eur(0)->split(1_000))->toHaveCount(1_000)
        ->and(fn (): array => $eur(5)->split(1_001))->toThrow(InvalidArgumentException::class, 'out of range');
});

it('parses and formats a plain decimal string', function (string $code, string $text, int $amount, string $formatted): void {
    $money = Money::parse($text, Currency::of($code));

    expect($money)->toEqual(new Money($amount, Currency::of($code)))
        ->and($money->toDecimalString())->toBe($formatted);
})->with([
    ['EUR', '-1234.56', -123456, '-1234.56'],
    ['EUR', '0.05', 5, '0.05'],
    ['EUR', '-0.05', -5, '-0.05'],
    ['EUR', '12.5', 1250, '12.50'],
    ['EUR', '12', 1200, '12.00'],
    ['JPY', '1500', 1500, '1500'],
    ['KWD', '1.234', 1234, '1.234'],
    ['EUR', '-92233720368547758.08', PHP_INT_MIN, '-92233720368547758.08'],
]);

it('refuses text it would have to guess or round', function (string $code, string $text): void {
    expect(fn (): Money => Money::parse($text, Currency::of($code)))->toThrow(InvalidArgumentException::class);
})->with([
    'too many decimals' => ['EUR', '1.005'],
    'thousands separator' => ['EUR', '1.000'],
    'decimals in a currency without' => ['JPY', '1.0'],
    'Dutch notation' => ['EUR', '1.234,56'],
    'symbol' => ['EUR', '€ 1.00'],
]);

it('has a JSON form with the amount as a decimal string', function () use ($eur): void {
    expect(json_encode($eur(-123456), JSON_THROW_ON_ERROR))->toBe('{"amount":"-1234.56","currency":"EUR"}');
});

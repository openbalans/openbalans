<?php

declare(strict_types=1);

use Openbalans\Core\Contracts\Money\Decimal;

it('keeps the value and scale it was given (LED-4)', function (string|int $value, string $text, int $scale): void {
    $decimal = Decimal::of($value);

    expect((string) $decimal)->toBe($text)
        ->and($decimal->scale())->toBe($scale);
})->with([
    'integer' => [42, '42', 0],
    'smallest integer' => [PHP_INT_MIN, '-9223372036854775808', 0],
    'trailing zeros' => ['1.2300', '1.2300', 4],
    'negative' => ['-0.05', '-0.05', 2],
    'negative zero' => ['-0.00', '0.00', 2],
    'leading zeros' => ['007.5', '7.5', 1],
    'more digits than a float holds' => ['12345678901234567890.123456789012345678', '12345678901234567890.123456789012345678', 18],
]);

it('refuses text that is not a plain decimal number', function (string $value): void {
    expect(fn (): Decimal => Decimal::of($value))->toThrow(InvalidArgumentException::class, 'Not a plain decimal number.');
})->with(['', ' ', '1,5', '1.', '.5', '+1', '1e3', '--1', '1.2.3', ' 1', "1\n", '0x1F', '1_000', 'NaN', '١']);

it('refuses a float (LED-4)', function (): void {
    expect(fn (): Decimal => Decimal::of(1.5))->toThrow(TypeError::class);
});

it('calculates exactly', function (): void {
    expect((string) Decimal::of('0.1')->plus(Decimal::of('0.25')))->toBe('0.35')
        ->and((string) Decimal::of('-1.10')->times(Decimal::of('0.5')))->toBe('-0.550');
});

it('moves the decimal point', function (int $places, string $expected): void {
    expect((string) Decimal::of('12.34')->shift($places))->toBe($expected);
})->with([
    [2, '1234.00'],
    [1, '123.40'],
    [0, '12.34'],
    [-1, '1.234'],
    [-3, '0.01234'],
]);

it('divides exactly and rounds once', function (string $dividend, string $divisor, int $scale, RoundingMode $mode, string $expected): void {
    expect((string) Decimal::of($dividend)->dividedBy(Decimal::of($divisor), $scale, $mode))->toBe($expected);
})->with([
    'endless' => ['1', '3', 4, RoundingMode::HalfAwayFromZero, '0.3333'],
    'exact half' => ['1', '8', 2, RoundingMode::HalfAwayFromZero, '0.13'],
    'exact half to even' => ['1', '8', 2, RoundingMode::HalfEven, '0.12'],
    'just over a half' => ['1.0000000000000000000000000001', '8', 2, RoundingMode::HalfEven, '0.13'],
    'small negative away from zero' => ['-1', '1000', 0, RoundingMode::AwayFromZero, '-1'],
    'negative divisor' => ['1', '-8', 2, RoundingMode::NegativeInfinity, '-0.13'],
    'divisor of minus one' => ['0.5', '-1', 0, RoundingMode::HalfAwayFromZero, '-1'],
    'divisor between minus one and zero' => ['1', '-0.3', 0, RoundingMode::NegativeInfinity, '-4'],
    'both negative' => ['-1', '-8', 2, RoundingMode::PositiveInfinity, '0.13'],
    'no remainder' => ['6', '3', 0, RoundingMode::AwayFromZero, '2'],
    'zero' => ['0', '3', 2, RoundingMode::AwayFromZero, '0.00'],
]);

it('refuses to divide by zero', function (): void {
    expect(fn (): Decimal => Decimal::of(1)->dividedBy(Decimal::of('0.0'), 2, RoundingMode::HalfEven))
        ->toThrow(InvalidArgumentException::class, 'zero');
});

it('limits the size of numbers and scales', function (): void {
    $one = Decimal::of(1);
    $mode = RoundingMode::HalfEven;

    expect((string) Decimal::of(str_repeat('9', 64)))->toBe(str_repeat('9', 64))
        ->and(fn (): Decimal => Decimal::of(str_repeat('9', 65)))->toThrow(InvalidArgumentException::class, 'too long')
        ->and($one->shift(-64)->scale())->toBe(64)
        ->and((string) $one->shift(64))->toBe('1'.str_repeat('0', 64))
        ->and(fn (): Decimal => $one->shift(65))->toThrow(InvalidArgumentException::class, 'out of range')
        ->and(fn (): Decimal => $one->shift(-65))->toThrow(InvalidArgumentException::class, 'out of range')
        ->and((string) $one->round(64, $mode))->toBe('1.'.str_repeat('0', 64))
        ->and(fn (): Decimal => $one->round(65, $mode))->toThrow(InvalidArgumentException::class, 'out of range')
        ->and(fn (): Decimal => $one->round(-1, $mode))->toThrow(InvalidArgumentException::class, 'out of range')
        ->and(fn (): Decimal => $one->dividedBy($one, -1, $mode))->toThrow(InvalidArgumentException::class, 'out of range')
        ->and(fn (): Decimal => $one->dividedBy($one, 65, $mode))->toThrow(InvalidArgumentException::class, 'out of range');
});

it('compares by value and not by scale', function (): void {
    expect(Decimal::of('1.5')->compareTo(Decimal::of('1.50')))->toBe(0)
        ->and(Decimal::of('1.49')->compareTo(Decimal::of('1.5')))->toBe(-1)
        ->and(Decimal::of('-1')->compareTo(Decimal::of('-2')))->toBe(1);
});

it('rounds with the mode that is asked for', function (RoundingMode $mode, array $expected): void {
    $rounded = array_map(
        fn (string $value): string => (string) Decimal::of($value)->round(0, $mode),
        ['2.5', '3.5', '-2.5', '2.4', '-2.6'],
    );

    expect($rounded)->toBe($expected);
})->with([
    [RoundingMode::HalfAwayFromZero, ['3', '4', '-3', '2', '-3']],
    [RoundingMode::HalfTowardsZero, ['2', '3', '-2', '2', '-3']],
    [RoundingMode::HalfEven, ['2', '4', '-2', '2', '-3']],
    [RoundingMode::HalfOdd, ['3', '3', '-3', '2', '-3']],
    [RoundingMode::TowardsZero, ['2', '3', '-2', '2', '-2']],
    [RoundingMode::AwayFromZero, ['3', '4', '-3', '3', '-3']],
    [RoundingMode::NegativeInfinity, ['2', '3', '-3', '2', '-3']],
    [RoundingMode::PositiveInfinity, ['3', '4', '-2', '3', '-2']],
]);

it('rounds to a number of decimals', function (): void {
    expect((string) Decimal::of('1.005')->round(2, RoundingMode::HalfAwayFromZero))->toBe('1.01');
});

it('becomes an integer only when nothing is lost', function (): void {
    expect(Decimal::of('-12.00')->toInt())->toBe(-12)
        ->and(Decimal::of('9223372036854775807')->toInt())->toBe(PHP_INT_MAX)
        ->and(Decimal::of('-9223372036854775808')->toInt())->toBe(PHP_INT_MIN)
        ->and(fn (): int => Decimal::of('12.01')->toInt())->toThrow(InvalidArgumentException::class, 'Not a whole number.')
        ->and(fn (): int => Decimal::of('9223372036854775808')->toInt())->toThrow(OverflowException::class, 'does not fit')
        ->and(fn (): int => Decimal::of('-9223372036854775809')->toInt())->toThrow(OverflowException::class);
});

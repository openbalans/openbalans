<?php

declare(strict_types=1);

use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Contracts\Money\Decimal;
use Openbalans\Core\Contracts\Money\ExchangeRate;
use Openbalans\Core\Contracts\Money\Money;
use Random\Engine\Mt19937;
use Random\Randomizer;

// Every run uses the same cases, so a failure can be repeated.
$repeat = function (int $times, Closure $check): void {
    $random = new Randomizer(new Mt19937(20261219));

    for ($case = 0; $case < $times; $case++) {
        $check($random, $case);
    }
};

// Mixes small and very large amounts; a plain random integer is nearly always very large.
$amount = fn (Randomizer $random, int $headroom = 0): int => $random->getInt(PHP_INT_MIN, PHP_INT_MAX) >> $random->getInt($headroom, 62);

$decimal = function (Randomizer $random): string {
    $scale = $random->getInt(0, 8);
    $digits = str_pad((string) $random->getInt(0, 999_999_999), $scale + 1, '0', STR_PAD_LEFT);
    $fraction = $scale === 0 ? '' : '.'.substr($digits, -$scale);

    return ($random->getInt(0, 1) === 1 ? '-' : '').substr($digits, 0, strlen($digits) - $scale).$fraction;
};

// Rounds numerator / divisor, which is positive, with whole numbers only, independent of BCMath.
$round = function (GMP $numerator, GMP $divisor, RoundingMode $mode): GMP {
    [$floor, $rest] = gmp_div_qr($numerator, $divisor, GMP_ROUND_MINUSINF);
    $half = gmp_cmp($rest * 2, $divisor);
    $negative = gmp_sign($numerator) < 0;
    $isOdd = gmp_testbit($floor, 0);

    $up = gmp_sign($rest) !== 0 && match ($mode) {
        RoundingMode::PositiveInfinity => true,
        RoundingMode::NegativeInfinity => false,
        RoundingMode::TowardsZero => $negative,
        RoundingMode::AwayFromZero => ! $negative,
        RoundingMode::HalfAwayFromZero => $half > 0 || ($half === 0 && ! $negative),
        RoundingMode::HalfTowardsZero => $half > 0 || ($half === 0 && $negative),
        RoundingMode::HalfEven => $half > 0 || ($half === 0 && $isOdd),
        RoundingMode::HalfOdd => $half > 0 || ($half === 0 && ! $isOdd),
    };

    return $up ? $floor + 1 : $floor;
};

it('gets the same amount back after adding and subtracting', function () use ($repeat, $amount): void {
    $currency = Currency::of('EUR');

    $repeat(1000, function (Randomizer $random) use ($amount, $currency): void {
        $first = new Money($amount($random, 1), $currency);
        $second = new Money($amount($random, 1), $currency);

        expect($first->plus($second)->minus($second)->amount)->toBe($first->amount)
            ->and($first->minus($second)->amount)->toBe($second->minus($first)->negated()->amount);
    });
});

it('allocates exactly the original amount', function () use ($repeat, $amount): void {
    $repeat(1000, function (Randomizer $random) use ($amount): void {
        $money = new Money($amount($random), Currency::of('EUR'));
        $ratios = [$random->getInt(1, 1000)];

        for ($extra = $random->getInt(0, 9); $extra > 0; $extra--) {
            $ratios[] = $random->getInt(0, 1000);
        }

        $parts = $money->allocate($ratios);
        $total = array_sum($ratios);

        expect($parts)->toHaveCount(count($ratios))
            ->and(Money::sum($parts, $money->currency)->amount)->toBe($money->amount);

        $isClose = fn (Money $part, int $ratio): bool => gmp_cmp(gmp_abs(gmp_init($part->amount) * $total - gmp_init($money->amount) * $ratio), $total) < 0;

        // No part is a whole minor unit or more away from its exact share.
        expect(array_map($isClose, $parts, $ratios))->not->toContain(false);
    });
});

it('allocates a negative amount as the mirror image of the positive', function () use ($repeat, $amount): void {
    $amounts = fn (Money ...$parts): array => array_map(fn (Money $part): int => $part->amount, $parts);

    $repeat(200, function (Randomizer $random) use ($amount, $amounts): void {
        $money = new Money($amount($random, 1), Currency::of('EUR'));
        $ratios = [1, $random->getInt(0, 99), $random->getInt(0, 99), $random->getInt(0, 99)];
        $mirrored = array_map(fn (Money $part): Money => $part->negated(), $money->allocate($ratios));

        expect($amounts(...$money->negated()->allocate($ratios)))->toBe($amounts(...$mirrored));
    });
});

it('parses what it formats', function (string $code) use ($repeat, $amount): void {
    $repeat(500, function (Randomizer $random) use ($amount, $code): void {
        $money = new Money($amount($random), Currency::of($code));

        expect(Money::parse($money->toDecimalString(), $money->currency)->amount)->toBe($money->amount);
    });
})->with(['JPY', 'EUR', 'KWD']);

it('multiplies and rounds like an independent calculation', function (RoundingMode $mode) use ($repeat, $amount, $decimal, $round): void {
    $repeat(500, function (Randomizer $random, int $case) use ($amount, $decimal, $round, $mode): void {
        $money = new Money($amount($random, 31), Currency::of('EUR'));
        $factor = $decimal($random);
        // Every other case is an exact half, which random factors almost never hit.
        $factor = $case % 2 === 0 ? $factor : $random->getInt(-500, 500).'.5';
        $scale = strlen((string) strrchr($factor, '.')) - (str_contains($factor, '.') ? 1 : 0);
        $expected = $round(gmp_init($money->amount) * gmp_init(str_replace('.', '', $factor), 10), gmp_pow(10, $scale), $mode);

        expect((string) $money->times(Decimal::of($factor), $mode)->amount)->toBe(gmp_strval($expected), "{$money->amount} × {$factor}");
    });
})->with(RoundingMode::cases());

it('takes a fraction like an independent calculation', function (RoundingMode $mode) use ($repeat, $amount, $round): void {
    $repeat(200, function (Randomizer $random) use ($amount, $round, $mode): void {
        $money = new Money($amount($random, 31), Currency::of('EUR'));
        $numerator = $random->getInt(-200, 200);
        // Small and even divisors give many exact halves.
        $divisor = $random->getInt(1, 20) * 2;
        $sign = $random->getInt(0, 1) * 2 - 1;
        $expected = $round(gmp_init($money->amount) * $numerator * $sign, gmp_init($divisor), $mode);
        $actual = $money->timesFraction(Decimal::of($numerator), Decimal::of($divisor * $sign), $mode);

        expect((string) $actual->amount)->toBe(gmp_strval($expected), "{$money->amount} × {$numerator} ÷ {$divisor} × {$sign}");
    });
})->with(RoundingMode::cases());

it('converts in both directions like an independent calculation', function (string $unit, string $quoted, RoundingMode $mode) use ($repeat, $amount, $round): void {
    $unit = Currency::of($unit);
    $quoted = Currency::of($quoted);

    $repeat(80, function (Randomizer $random) use ($amount, $round, $unit, $quoted, $mode): void {
        $rate = $random->getInt(1, 9_999_999);
        $exchange = new ExchangeRate($unit, $quoted, Decimal::of($rate)->shift(-4));
        $minor = $amount($random, 34);
        // One unit of $unit is $rate / 10^4 units of the quoted currency.
        $unitScale = gmp_pow(10, $unit->minorUnitDigits + 4);
        $quotedScale = gmp_pow(10, $quoted->minorUnitDigits) * $rate;

        expect((string) $exchange->convert(new Money($minor, $unit), $mode)->amount)->toBe(gmp_strval($round($minor * $quotedScale, $unitScale, $mode)))
            ->and((string) $exchange->convert(new Money($minor >> 10, $quoted), $mode)->amount)->toBe(gmp_strval($round(($minor >> 10) * $unitScale, $quotedScale, $mode)));
    });
})->with([['EUR', 'USD'], ['EUR', 'JPY'], ['EUR', 'KWD'], ['JPY', 'KWD']])->with([RoundingMode::HalfAwayFromZero, RoundingMode::HalfEven, RoundingMode::NegativeInfinity]);

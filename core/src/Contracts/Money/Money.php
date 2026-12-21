<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Money;

use BcMath\Number;
use InvalidArgumentException;
use JsonSerializable;
use RoundingMode;
use SensitiveParameter;

/** An amount in whole minor units, such as cents, with its currency (LED-3). */
final readonly class Money implements JsonSerializable
{
    use RefusesSerialization;

    /** More instalments than anyone agrees on, and it keeps a mistyped number from filling the memory. */
    private const int MAX_PARTS = 1_000;

    public int $amount;

    /** @param int $amount */
    public function __construct(mixed $amount, public Currency $currency)
    {
        $this->amount = Input::integer($amount);
    }

    /** @param string $text */
    public static function parse(#[SensitiveParameter] mixed $text, Currency $currency): self
    {
        $decimal = Decimal::of(Input::text($text));

        // Refused even when the extra decimals are zeros: "1.000" may well mean a thousand euros.
        if ($decimal->scale() > $currency->minorUnitDigits) {
            throw new InvalidArgumentException('The amount has more decimals than its currency allows.');
        }

        return new self($decimal->shift($currency->minorUnitDigits)->toInt(), $currency);
    }

    /** @param iterable<self> $amounts */
    public static function sum(iterable $amounts, Currency $currency): self
    {
        $exact = Decimal::of(0);
        $total = 0;

        foreach ($amounts as $money) {
            self::assertSameCurrency($currency, $money->currency);
            $amount = $money->amount;

            // Whole integers are much faster, so exact numbers only take over what would overflow.
            if ($amount > 0 ? $total > PHP_INT_MAX - $amount : $total < PHP_INT_MIN - $amount) {
                $exact = $exact->plus(Decimal::of($total));
                $total = 0;
            }

            $total += $amount;
        }

        return new self($exact->plus(Decimal::of($total))->toInt(), $currency);
    }

    public function plus(self $other): self
    {
        return self::sum([$this, $other], $this->currency);
    }

    public function minus(self $other): self
    {
        self::assertSameCurrency($this->currency, $other->currency);

        return $this->withAmount(Decimal::of($this->amount)->plus(Decimal::of($other->amount)->times(Decimal::of(-1))));
    }

    public function negated(): self
    {
        return $this->withAmount(Decimal::of($this->amount)->times(Decimal::of(-1)));
    }

    public function times(Decimal $factor, RoundingMode $mode): self
    {
        return $this->withAmount(Decimal::of($this->amount)->times($factor)->round(0, $mode));
    }

    /** For VAT out of a price including VAT (21 / 121) or the share of a partial payment. */
    public function timesFraction(Decimal $numerator, Decimal $denominator, RoundingMode $mode): self
    {
        return $this->withAmount(Decimal::of($this->amount)->times($numerator)->dividedBy($denominator, 0, $mode));
    }

    /** Rounds to whole euros, for example, as in a VAT return. */
    public function roundedToWholeUnits(RoundingMode $mode): self
    {
        $digits = $this->currency->minorUnitDigits;

        return $this->withAmount(Decimal::of($this->amount)->shift(-$digits)->round(0, $mode)->shift($digits));
    }

    /**
     * Rounds every part towards zero. Minor units left over go to the parts that lost most, and to the first in a tie.
     *
     * @param  list<int>  $ratios
     * @return list<self>
     */
    public function allocate(array $ratios): array
    {
        $total = $this->totalOf($ratios);
        $shares = [];
        $lost = [];

        foreach ($ratios as $ratio) {
            [$share, $rest] = new Number($this->amount)->mul($ratio)->divmod($total);
            $shares[] = (int) (string) $share;
            $lost[] = $rest;
        }

        $unit = $this->amount <=> 0;
        uasort($lost, fn (Number $a, Number $b): int => $b->compare($a) * $unit);
        $left = abs($this->amount - array_sum($shares));
        $extra = array_fill_keys(array_slice(array_keys($lost), 0, $left), $unit);

        return array_map(
            fn (int $share, int $index): self => new self($share + ($extra[$index] ?? 0), $this->currency),
            $shares,
            array_keys($shares),
        );
    }

    /** @return list<self> */
    public function split(int $parts): array
    {
        if ($parts < 1 || $parts > self::MAX_PARTS) {
            throw new InvalidArgumentException('The number of parts is out of range.');
        }

        return $this->allocate(array_fill(0, $parts, 1));
    }

    public function compareTo(self $other): int
    {
        self::assertSameCurrency($this->currency, $other->currency);

        return $this->amount <=> $other->amount;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isPositive(): bool
    {
        return $this->amount > 0;
    }

    /** A plain decimal string such as "-1234.56", for files and APIs. Screens format for the reader themselves. */
    public function toDecimalString(): string
    {
        return (string) Decimal::of($this->amount)->shift(-$this->currency->minorUnitDigits);
    }

    /**
     * A decimal string, because an integer reads as whole euros and JavaScript loses digits in large numbers.
     *
     * @return array{amount: string, currency: string}
     */
    public function jsonSerialize(): array
    {
        return ['amount' => $this->toDecimalString(), 'currency' => $this->currency->code];
    }

    private function withAmount(Decimal $amount): self
    {
        return new self($amount->toInt(), $this->currency);
    }

    /** @param list<int> $ratios */
    private function totalOf(array $ratios): Number
    {
        $total = new Number(0);

        foreach ($ratios as $ratio) {
            if (Input::integer($ratio) < 0) {
                throw new InvalidArgumentException('A ratio cannot be negative.');
            }

            $total = $total->add($ratio);
        }

        return $total->compare(0) > 0 ? $total : throw new InvalidArgumentException('At least one ratio must be positive.');
    }

    private static function assertSameCurrency(Currency $one, Currency $other): void
    {
        if (! $one->equals($other)) {
            throw new InvalidArgumentException('Cannot combine amounts in different currencies.');
        }
    }
}

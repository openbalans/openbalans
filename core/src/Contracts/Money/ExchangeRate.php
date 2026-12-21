<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Money;

use InvalidArgumentException;
use RoundingMode;

/** One unit of the currency $unit is $rate units of the quoted currency. The ECB quotes as 1 EUR = 1.0875 USD. */
final readonly class ExchangeRate
{
    use RefusesSerialization;

    public function __construct(public Currency $unit, public Currency $quoted, public Decimal $rate)
    {
        if ($unit->code === $quoted->code) {
            throw new InvalidArgumentException('An exchange rate needs two different currencies.');
        }

        if ($rate->compareTo(Decimal::of(0)) <= 0) {
            throw new InvalidArgumentException('An exchange rate must be positive.');
        }
    }

    /** Converts to the other currency of this rate: unit multiplies, quoted divides. */
    public function convert(Money $money, RoundingMode $mode): Money
    {
        $amount = Decimal::of($money->amount);
        $digits = $this->quoted->minorUnitDigits - $this->unit->minorUnitDigits;

        if ($money->currency->equals($this->unit)) {
            return new Money($amount->times($this->rate)->shift($digits)->round(0, $mode)->toInt(), $this->quoted);
        }

        if ($money->currency->equals($this->quoted)) {
            return new Money($amount->shift(-$digits)->dividedBy($this->rate, 0, $mode)->toInt(), $this->unit);
        }

        throw new InvalidArgumentException('The amount is not in a currency of this exchange rate.');
    }
}

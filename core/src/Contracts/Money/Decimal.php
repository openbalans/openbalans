<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Money;

use BcMath\Number;
use InvalidArgumentException;
use JsonSerializable;
use OverflowException;
use RoundingMode;
use SensitiveParameter;
use Stringable;

/** An exact decimal number for rates and unit prices (LED-4). */
final readonly class Decimal implements JsonSerializable, Stringable
{
    use RefusesSerialization;

    /** Far more than the 19 digits of the largest amount plus any rate, and it keeps hostile input cheap. */
    private const int MAX_LENGTH = 64;

    private function __construct(private Number $number) {}

    /** @param string|int $value */
    public static function of(#[SensitiveParameter] mixed $value): self
    {
        if (is_int($value)) {
            return new self(new Number($value));
        }

        $text = Input::text($value);

        if (strlen($text) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('The number is too long.');
        }

        // is_numeric() also accepts exponents, spaces, a plus sign and a bare decimal point.
        if (! is_numeric($text) || preg_match('/[^\d.-]|\A-?\.|\.\z/', $text) === 1) {
            throw new InvalidArgumentException('Not a plain decimal number.');
        }

        return new self(new Number($text));
    }

    public function scale(): int
    {
        return $this->number->scale;
    }

    public function plus(self $other): self
    {
        return new self($this->number->add($other->number));
    }

    public function times(self $factor): self
    {
        return new self($this->number->mul($factor->number));
    }

    /** Multiplies by ten to the power $places, which is exact for negative places too. */
    public function shift(int $places): self
    {
        $this->assertWithin(-self::MAX_LENGTH, $places);

        $ten = new Number($places < 0 ? '0.1' : '10');

        return new self($this->number->mul($ten->pow(abs($places))));
    }

    /** Rounds once, on the exact quotient. */
    public function dividedBy(self $divisor, int $scale, RoundingMode $mode): self
    {
        $this->assertWithin(0, $scale);

        if ($divisor->number->compare(0) === 0) {
            throw new InvalidArgumentException('Cannot divide by zero.');
        }

        [$quotient, $rest] = $this->shift($scale)->number->divmod($divisor->number);
        $sign = $rest->compare(0) * $divisor->number->compare(0);

        // Only whether the rest is less than, exactly or more than half matters for rounding, so a short
        // fraction stands in for an endless one.
        $fraction = match ($this->absolute($rest)->mul(2)->compare($this->absolute($divisor->number))) {
            -1 => '0.25',
            0 => '0.5',
            default => '0.75',
        };

        return new self($quotient->add(new Number($fraction)->mul($sign))->round(0, $mode))->shift(-$scale);
    }

    public function round(int $scale, RoundingMode $mode): self
    {
        $this->assertWithin(0, $scale);

        return new self($this->number->round($scale, $mode));
    }

    public function compareTo(self $other): int
    {
        return $this->number->compare($other->number);
    }

    public function toInt(): int
    {
        $whole = $this->number->round(0, RoundingMode::TowardsZero);

        if ($whole->compare($this->number) !== 0) {
            throw new InvalidArgumentException('Not a whole number.');
        }

        if ($whole->compare(PHP_INT_MIN) < 0 || $whole->compare(PHP_INT_MAX) > 0) {
            throw new OverflowException('The amount does not fit in an integer.');
        }

        return (int) (string) $whole;
    }

    /** As text, because a JSON number may become a float. */
    public function jsonSerialize(): string
    {
        return (string) $this;
    }

    public function __toString(): string
    {
        return (string) $this->number;
    }

    private function absolute(Number $number): Number
    {
        return $number->compare(0) < 0 ? $number->mul(-1) : $number;
    }

    private function assertWithin(int $minimum, int $places): void
    {
        if ($places < $minimum || $places > self::MAX_LENGTH) {
            throw new InvalidArgumentException('The number of decimal places is out of range.');
        }
    }
}

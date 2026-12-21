<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Money;

use DateTimeInterface;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class Currency
{
    use RefusesSerialization;

    private function __construct(public string $code, public int $minorUnitDigits) {}

    /** Accepts withdrawn codes too, because older books contain them. */
    public static function of(#[SensitiveParameter] string $code): self
    {
        return new self($code, self::data()['digits'][$code] ?? throw new InvalidArgumentException('Unknown currency code.'));
    }

    /** Only for values this application stored itself, such as in the database or a job. The stored digits count, not the list, so an amount never changes its value. */
    public static function fromStorage(string $code, int $minorUnitDigits): self
    {
        if (preg_match('/\A[A-Z]{3}\z/', $code) !== 1 || $minorUnitDigits < 0 || $minorUnitDigits > 4) {
            throw new InvalidArgumentException('Not a valid stored currency.');
        }

        return new self($code, $minorUnitDigits);
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code && $this->minorUnitDigits === $other->minorUnitDigits;
    }

    /**
     * ISO 4217 gives the month of withdrawal only, so that whole month counts. It gives no start dates.
     * Use it for a warning: late payments and corrections still arrive after the withdrawal.
     */
    public function isActiveOn(DateTimeInterface $date): bool
    {
        $data = self::data();

        return isset($data['digits'][$this->code]) && $date->format('Y-m') <= ($data['withdrawn'][$this->code] ?? '9999-12');
    }

    /** @return array{digits: array<string, int>, withdrawn: array<string, string>} */
    private static function data(): array
    {
        /** @var array{digits: array<string, int>, withdrawn: array<string, string>} $data */
        static $data = require __DIR__.'/../../../data/currencies.php';

        return $data;
    }
}

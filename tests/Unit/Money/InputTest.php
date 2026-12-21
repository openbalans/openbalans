<?php

declare(strict_types=1);

use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Contracts\Money\Decimal;
use Openbalans\Core\Contracts\Money\ExchangeRate;
use Openbalans\Core\Contracts\Money\Money;

$eur = fn (): Currency => Currency::of('EUR');

it('refuses a float under strict types (LED-3, LED-4)', function (Closure $operation): void {
    expect($operation)->toThrow(TypeError::class);
})->with([
    'amount' => [fn (): Money => new Money(1.0, $eur())],
    'factor' => [fn (): Money => new Money(1, $eur())->times(1.5, RoundingMode::HalfEven)],
    'rate' => [fn (): ExchangeRate => new ExchangeRate($eur(), Currency::of('USD'), 1.5)],
    'ratio' => [fn (): array => new Money(1, $eur())->allocate([0.5, 0.5])],
    'parts' => [fn (): array => new Money(1, $eur())->split(2.0)],
    'text' => [fn (): Money => Money::parse(1.5, $eur())],
    'decimal' => [fn (): Decimal => Decimal::of(1.5)],
]);

// Internal functions call without strict types, just like a file that does not declare them.
it('refuses a float from a caller without strict types (LED-3, LED-4)', function (Closure $operation): void {
    expect($operation)->toThrow(TypeError::class, 'Expected a');
})->with([
    'decimal' => [fn (): array => array_map(Decimal::of(...), [1.5])],
    'whole decimal' => [fn (): array => array_map(Decimal::of(...), [1.0])],
    'amount' => [fn (): Money => new ReflectionClass(Money::class)->newInstance(1.0, $eur())],
    'text' => [fn (): array => array_map(Money::parse(...), [1.5], [$eur()])],
    'ratio as text' => [fn (): mixed => array_map(new Money(1, $eur())->allocate(...), [['1']])],
]);

it('refuses an integer as text, because it may be cents', function () use ($eur): void {
    expect(fn (): array => array_map(Money::parse(...), [1234], [$eur()]))->toThrow(TypeError::class, 'Expected a string');
});

it('keeps input out of exceptions and their traces', function (Closure $operation): void {
    $ignoreArguments = (string) ini_set('zend.exception_ignore_args', '0');
    $thrown = null;

    try {
        $operation('NL00TEST0123456789');
    } catch (InvalidArgumentException $exception) {
        $thrown = $exception;
    } finally {
        ini_set('zend.exception_ignore_args', $ignoreArguments);
    }

    $own = array_filter($thrown?->getTrace() ?? [], fn (array $frame): bool => str_starts_with($frame['class'] ?? '', 'Openbalans\\'));

    expect($thrown)->toBeInstanceOf(InvalidArgumentException::class)
        ->and($thrown->getMessage())->not->toContain('NL00')
        ->and($own)->not->toBe([])
        ->and(array_column($own, 'args'))->not->toBe([])
        ->and(print_r(array_column($own, 'args'), true))->not->toContain('[0] => NL00');
})->with([
    'decimal' => [Decimal::of(...)],
    'amount' => [fn (string $input): Money => Money::parse($input, Currency::of('EUR'))],
    'currency' => [Currency::of(...)],
]);

it('cannot be serialized, so no invalid object can come back', function (Closure $make): void {
    $object = $make();
    $class = $object::class;

    expect(fn (): string => serialize($object))->toThrow(LogicException::class, 'plain values')
        ->and(fn (): mixed => unserialize(sprintf('O:%d:"%s":0:{}', strlen($class), $class)))->toThrow(LogicException::class, 'plain values');
})->with([
    'currency' => [$eur],
    'decimal' => [fn (): Decimal => Decimal::of(1)],
    'money' => [fn (): Money => new Money(1, $eur())],
    'exchange rate' => [fn (): ExchangeRate => new ExchangeRate($eur(), Currency::of('USD'), Decimal::of(1))],
]);

<?php

declare(strict_types=1);

use Illuminate\Support\LazyCollection;
use Openbalans\Core\Administrations\AcrossAdministrations;
use Openbalans\Core\Administrations\CurrentAdministration;

// Its rows would be read after the scope ended, where the database no longer lets them through (ADR-0020).
it('refuses a result that reads later (DATA-1)', function (Closure $later): void {
    expect(fn (): mixed => app(AcrossAdministrations::class)->run($later))->toThrow(LogicException::class, 'later');
})->with([
    'lazy collection' => [fn (): LazyCollection => LazyCollection::make([1])],
    'generator' => [function (): Generator {
        yield 1;
    }],
]);

it('gives other results back and ends the scope afterwards (DATA-1)', function (): void {
    $across = app(AcrossAdministrations::class);

    expect($across->run(fn (): array => [$across->isOn()]))->toBe([true])
        ->and($across->isOn())->toBeFalse();
});

it('refuses a result that reads later inside the administration itself too (DATA-1)', function (): void {
    expect(fn (): mixed => app(CurrentAdministration::class)->run(
        7,
        fn (): mixed => app(AcrossAdministrations::class)->runFor(7, fn (): LazyCollection => LazyCollection::make([1])),
    ))->toThrow(LogicException::class, 'later');
});

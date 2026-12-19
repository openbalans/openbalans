<?php

declare(strict_types=1);

use Tests\Fixtures\MisplacedModel;
use Tests\Fixtures\Models\ForgottenModel;
use Tests\Fixtures\Models\OverriddenModel;
use Tests\Fixtures\Models\ScopedModel;
use Tests\Fixtures\Models\SoftDeletedModel;
use Tests\Support\Models;

$root = dirname(__DIR__, 2);
$packageModels = fn (): array => Models::in((array) glob($root.'/packages/*/src', GLOB_ONLYDIR));

it('finds every model in a directory', function (): void {
    expect(Models::in([__DIR__.'/../Fixtures']))->toEqualCanonicalizing([
        MisplacedModel::class, ForgottenModel::class, OverriddenModel::class, ScopedModel::class, SoftDeletedModel::class,
    ]);
});

it('keeps the models of every package in its Models namespace (ARC-2)', function () use ($packageModels): void {
    expect(Models::misplaced($packageModels()))->toBe([]);
});

it('has no models in the application itself (ARC-2)', function () use ($root): void {
    expect(Models::in([$root.'/app']))->toBe([]);
});

it('reports a model outside the Models namespace (ARC-2)', function (): void {
    expect(Models::misplaced([MisplacedModel::class, ScopedModel::class]))->toBe([MisplacedModel::class]);
});

it('scopes every model to its administration unless it is exempt (DATA-1)', function () use ($packageModels): void {
    expect(Models::withoutScope('administration', $packageModels(), exempt: []))->toBe([]);
});

it('reports every model without the named scope (DATA-1)', function (): void {
    $models = [ForgottenModel::class, OverriddenModel::class, ScopedModel::class, SoftDeletedModel::class];

    expect(Models::withoutScope('owner', $models))
        ->toBe([ForgottenModel::class, OverriddenModel::class, SoftDeletedModel::class])
        ->and(Models::withoutScope('owner', $models, exempt: [ForgottenModel::class]))
        ->toBe([OverriddenModel::class, SoftDeletedModel::class]);
});

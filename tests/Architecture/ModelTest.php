<?php

declare(strict_types=1);

use Openbalans\Platform\Administrations\BelongsToAdministration;
use Openbalans\Platform\Administrations\UsesSingleTable;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\GrantedRight;
use Openbalans\Platform\Models\Installation;
use Openbalans\Platform\Models\Invitation;
use Openbalans\Platform\Models\Passkey;
use Openbalans\Platform\Models\PasskeyChallenge;
use Openbalans\Platform\Models\RecoveryCode;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\Models\SignInBrake;
use Openbalans\Platform\Models\User;
use Tests\Fixtures\MisplacedModel;
use Tests\Fixtures\Models\ForgottenModel;
use Tests\Fixtures\Models\HasOwner;
use Tests\Fixtures\Models\OverriddenModel;
use Tests\Fixtures\Models\ScopedModel;
use Tests\Fixtures\Models\SoftDeletedModel;
use Tests\Support\Models;

$root = dirname(__DIR__, 2);
$packageModels = fn (): array => Models::in((array) glob($root.'/packages/*/src', GLOB_ONLYDIR));

// Models without administration data.
$exempt = [
    Administration::class, GrantedRight::class, Installation::class, Passkey::class, PasskeyChallenge::class, RecoveryCode::class, SecurityEvent::class, SignIn::class, SignInBrake::class, User::class,
    // Whoever opens the link has no administration yet, so Invitations itself filters on it.
    Invitation::class,
];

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

it('scopes every model to its administration unless it is exempt (DATA-1)', function () use ($packageModels, $exempt): void {
    expect(Models::withoutScope('administration', $packageModels(), exempt: $exempt))->toBe([]);
});

it('limits every query of those models, also without the scope (DATA-1)', function () use ($packageModels, $exempt): void {
    expect(Models::withoutTrait(BelongsToAdministration::class, $packageModels(), $exempt))->toBe([])
        ->and(Models::withoutTrait(HasOwner::class, [ForgottenModel::class, ScopedModel::class]))->toBe([ForgottenModel::class]);
});

it('keeps every exempt model in its own table (DATA-1)', function () use ($exempt): void {
    expect(Models::withoutTrait(UsesSingleTable::class, $exempt))->toBe([]);
});

it('reports every model without the named scope (DATA-1)', function (): void {
    $models = [ForgottenModel::class, OverriddenModel::class, ScopedModel::class, SoftDeletedModel::class];

    expect(Models::withoutScope('owner', $models))
        ->toBe([ForgottenModel::class, OverriddenModel::class, SoftDeletedModel::class])
        ->and(Models::withoutScope('owner', $models, exempt: [ForgottenModel::class]))
        ->toBe([OverriddenModel::class, SoftDeletedModel::class]);
});

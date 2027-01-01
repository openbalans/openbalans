<?php

declare(strict_types=1);

use Openbalans\Core\Administrations\BelongsToAdministration;
use Openbalans\Core\Administrations\UsesSingleTable;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Models\AgentConnection;
use Openbalans\Core\Models\AgentGrant;
use Openbalans\Core\Models\EnabledExtension;
use Openbalans\Core\Models\ExtensionAdministration;
use Openbalans\Core\Models\GrantedRight;
use Openbalans\Core\Models\Installation;
use Openbalans\Core\Models\Invitation;
use Openbalans\Core\Models\OAuthClient;
use Openbalans\Core\Models\OAuthCode;
use Openbalans\Core\Models\Passkey;
use Openbalans\Core\Models\PasskeyChallenge;
use Openbalans\Core\Models\RecoveryCode;
use Openbalans\Core\Models\SecurityEvent;
use Openbalans\Core\Models\SignIn;
use Openbalans\Core\Models\SignInBrake;
use Openbalans\Core\Models\User;
use Tests\Fixtures\MisplacedModel;
use Tests\Fixtures\Models\ForgottenModel;
use Tests\Fixtures\Models\HasOwner;
use Tests\Fixtures\Models\OverriddenModel;
use Tests\Fixtures\Models\ScopedModel;
use Tests\Fixtures\Models\SoftDeletedModel;
use Tests\Support\Models;

$root = dirname(__DIR__, 2);
$coreModels = fn (): array => Models::in([$root.'/core/src']);

// Models without administration data.
$exempt = [
    Administration::class, GrantedRight::class, Installation::class, Passkey::class, PasskeyChallenge::class, RecoveryCode::class, SecurityEvent::class, SignIn::class, SignInBrake::class, User::class,
    // Whoever opens the link has no administration yet, so Invitations itself filters on it.
    Invitation::class,
    // Whoever presents the token of an agent has no administration yet, so AgentConnections itself filters on it (ADR-0018).
    AgentConnection::class,
    // OAuth clients register for the whole installation; a grant and its codes have no administration of their own, only its connections do (ADR-0021).
    OAuthClient::class, AgentGrant::class, OAuthCode::class,
    // Which extensions are on, and where: chosen for the whole installation, outside every administration (ADR-0017).
    EnabledExtension::class, ExtensionAdministration::class,
];

it('finds every model in a directory', function (): void {
    expect(Models::in([__DIR__.'/../Fixtures']))->toEqualCanonicalizing([
        MisplacedModel::class, ForgottenModel::class, OverriddenModel::class, ScopedModel::class, SoftDeletedModel::class,
    ]);
});

it('keeps the models of the core in a Models namespace (ARC-2)', function () use ($coreModels): void {
    expect(Models::misplaced($coreModels()))->toBe([]);
});

it('reports a model outside the Models namespace (ARC-2)', function (): void {
    expect(Models::misplaced([MisplacedModel::class, ScopedModel::class]))->toBe([MisplacedModel::class]);
});

it('scopes every model to its administration unless it is exempt (DATA-1)', function () use ($coreModels, $exempt): void {
    expect(Models::withoutScope('administration', $coreModels(), exempt: $exempt))->toBe([]);
});

it('limits every query of those models, also without the scope (DATA-1)', function () use ($coreModels, $exempt): void {
    expect(Models::withoutTrait(BelongsToAdministration::class, $coreModels(), $exempt))->toBe([])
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

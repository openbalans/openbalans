<?php

declare(strict_types=1);

use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Administrations\AssignOwner;
use Openbalans\Platform\Actions\Administrations\CreateAdministration;
use Openbalans\Platform\Actions\Administrations\ListAllAdministrations;
use Openbalans\Platform\Actions\Administrations\ListMyAdministrations;
use Openbalans\Platform\Actions\Administrations\PreviewOwner;
use Openbalans\Platform\Actions\Installation\ViewSecurityLog;
use Openbalans\Platform\Actions\Members\LeaveAdministration;
use Openbalans\Platform\Console\Install;
use Openbalans\Platform\Installation\InstallationRights;
use Openbalans\Platform\Invitations\InvitationLinks;
use Openbalans\Platform\Invitations\Invitations;
use Openbalans\Platform\Members\Access;
use Openbalans\Platform\Members\Members;
use Openbalans\Platform\Members\RolePermissions;
use Openbalans\Platform\Models\GrantedRight;
use Openbalans\Platform\Models\Invitation;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\Runner\ActionLog;
use Openbalans\Platform\Runner\Definition;
use Tests\Support\Actions\ActionClasses;
use Tests\Support\SourceCode;

$root = dirname(__DIR__, 2);
$everywhere = [$root.'/app', $root.'/extensions', $root.'/packages', $root.'/resources', $root.'/routes'];
$sources = ActionClasses::directories($root);

it('never asks for whom an action on the own account is (SEC-5)', function () use ($sources): void {
    $fields = [];

    foreach (ActionClasses::in($sources) as $action) {
        $definition = Definition::of($action);

        if ($definition->operation->scope === Scope::Account) {
            $fields[$definition->operation->name] = array_map(fn (ReflectionProperty $field): string => $field->getName(), new ReflectionClass($definition->input)->getProperties());
        }
    }

    ksort($fields);

    // Exact, so every new field gets a look: none may name the person whose account it is.
    expect($fields)->toBe([
        'administrations.list_mine' => [], 'members.leave' => ['administration'],
        'sign_in.confirm' => ['password', 'code'], 'sign_in.list' => [], 'sign_in.revoke' => ['signIn'], 'sign_in.sign_out' => [],
    ]);
});

arch('only the runner writes the security log, and one action shows it (AUD-1)')
    ->expect(SecurityEvent::class)->toOnlyBeUsedIn([ActionLog::class, ViewSecurityLog::class]);

it('reaches the security log in no other way than its model and the clean-up (AUD-1)', function () use ($everywhere): void {
    expect(array_keys(new SourceCode(name: '~^$a~', text: '~\bsecurity_log\b~', code: '~^$a~')->in($everywhere)))->toBe([
        'packages/platform/src/Console/CleanSecurityLog.php',
        'packages/platform/src/Models/SecurityEvent.php',
    ]);
});

arch('only these look outside the current administration (DATA-1)')->expect(Access::class)->toOnlyBeUsedIn([
    Members::class, RolePermissions::class, InvitationLinks::class, AssignOwner::class, PreviewOwner::class, CreateAdministration::class,
    LeaveAdministration::class, ListAllAdministrations::class, ListMyAdministrations::class,
]);

it('looks outside the current administration in these ways only (DATA-1)', function (): void {
    $methods = array_map(fn (ReflectionMethod $method): string => $method->getName(), new ReflectionClass(Access::class)->getMethods(ReflectionMethod::IS_PUBLIC));

    expect($methods)->toBe(['__construct', 'of', 'overview', 'find', 'lock', 'owners', 'add', 'makeOwner', 'remove']);
});

arch('only these reach invitations, which have no administration scope (DATA-1)')->expect(Invitation::class)
    ->toOnlyBeUsedIn([Invitations::class, InvitationLinks::class, Install::class]);

arch('only these reach installation rights (SEC-5)')->expect(GrantedRight::class)->toOnlyBeUsedIn([InstallationRights::class, Install::class]);

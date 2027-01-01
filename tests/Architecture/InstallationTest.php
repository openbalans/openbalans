<?php

declare(strict_types=1);

use Openbalans\Core\Actions\Administrations\AssignOwner;
use Openbalans\Core\Actions\Administrations\CreateAdministration;
use Openbalans\Core\Actions\Administrations\ListAllAdministrations;
use Openbalans\Core\Actions\Administrations\ListMyAdministrations;
use Openbalans\Core\Actions\Administrations\PreviewOwner;
use Openbalans\Core\Actions\Agents\ConnectAgent;
use Openbalans\Core\Actions\Installation\ViewSecurityLog;
use Openbalans\Core\Actions\Members\LeaveAdministration;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\WriteAccess;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Agents\AgentEntrance;
use Openbalans\Core\Console\Install;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Contracts\Agents\Agent;
use Openbalans\Core\Installation\InstallationPermissions;
use Openbalans\Core\Installation\InstallationRights;
use Openbalans\Core\Invitations\InvitationLinks;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Invitations\Recovery;
use Openbalans\Core\Invitations\RecoveryLinks;
use Openbalans\Core\Members\Access;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\Members\Members;
use Openbalans\Core\Members\RolePermissions;
use Openbalans\Core\Models\AgentConnection;
use Openbalans\Core\Models\GrantedRight;
use Openbalans\Core\Models\Invitation;
use Openbalans\Core\Models\SecurityEvent;
use Openbalans\Core\Runner\ActionLog;
use Openbalans\Core\Runner\Definition;
use Openbalans\Core\Trace;
use Tests\Support\Actions\ActionClasses;
use Tests\Support\SourceCode;

$root = dirname(__DIR__, 2);
$everywhere = [$root.'/core', $root.'/extensions'];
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
        'account.add_passkey' => ['name', 'passkey'], 'account.change_password' => ['password'], 'account.remove_passkey' => ['passkey'], 'account.remove_password' => [],
        'account.rename_passkey' => ['passkey', 'name'], 'account.renew_recovery_codes' => [], 'account.set_app' => ['appSecret', 'code', 'password'],
        'account.start_app' => ['password'], 'account.start_passkey' => [], 'account.view' => [],
        'administrations.list_mine' => [], 'agents.connect' => ['administration', 'label', 'extension', 'propose'], 'agents.disconnect' => ['agent'],
        'agents.grant' => ['client', 'label', 'extension', 'administrations', 'propose'], 'agents.list' => [],
        'invitations.accept' => ['token'], 'invitations.open' => ['token'], 'members.leave' => ['administration'],
        'sign_in.confirm' => ['password', 'code'], 'sign_in.confirm_with_passkey' => ['answer'], 'sign_in.list' => [], 'sign_in.revoke' => ['signIn'],
        'sign_in.sign_out' => [], 'sign_in.start_passkey_confirmation' => [],
    ]);
});

// An agent in several administrations names one with this argument, which the gate takes out (ADR-0021).
it('gives no action in an administration an input field named like the argument of the agent gate (DATA-1)', function () use ($sources): void {
    $clashes = [];

    foreach (ActionClasses::in($sources) as $action) {
        $definition = Definition::of($action);
        $fields = $definition->input === null ? [] : array_map(fn (ReflectionProperty $field): string => $field->getName(), new ReflectionClass($definition->input)->getProperties());

        if ($definition->operation->scope === Scope::Administration && in_array(Agent::ADMINISTRATION, $fields, true)) {
            $clashes[] = $definition->operation->name;
        }
    }

    expect($clashes)->toBe([]);
});

it('lets a guest and the system do exactly this (SEC-5)', function () use ($sources): void {
    $permissions = new InstallationPermissions(new InstallationRights(new CurrentUser(new Trace), new WriteAccess));
    $allowed = function (RequesterKind $kind) use ($permissions, $sources): array {
        $operations = array_map(fn (string $action): Operation => Definition::of($action)->operation, ActionClasses::in($sources));
        $names = array_map(fn (Operation $operation): string => $operation->name, array_filter($operations, fn (Operation $operation): bool => $permissions->allows(new Requester($kind, 'x'), $operation)));
        sort($names);

        return $names;
    };

    expect($allowed(RequesterKind::Guest))->toBe([
        'agents.revoke_reused', 'invitations.accept_as_new', 'invitations.open', 'invitations.start_app', 'invitations.start_passkey',
        'sign_in.start_passkey', 'sign_in.with_passkey', 'sign_in.with_password',
        'users.open_recovery', 'users.recover', 'users.start_recovery_app', 'users.start_recovery_passkey',
    ])->and($allowed(RequesterKind::System))->toBe([
        'administrations.assign_owner', 'administrations.preview_owner', 'agents.preview_person', 'extensions.disable', 'extensions.enable', 'extensions.list', 'extensions.view',
        'installation.start', 'users.preview_recovery', 'users.start_recovery',
    ]);
});

arch('only the runner writes the security log, and one action shows it (AUD-1)')
    ->expect(SecurityEvent::class)->toOnlyBeUsedIn([ActionLog::class, ViewSecurityLog::class]);

it('reaches the security log in no other way than its model and the clean-up (AUD-1)', function () use ($everywhere): void {
    expect(array_keys(new SourceCode(name: '~^$a~', text: '~\bsecurity_log\b~', code: '~^$a~')->in($everywhere)))->toBe([
        'core/src/Console/CleanSecurityLog.php',
        'core/src/Models/SecurityEvent.php',
    ]);
});

arch('only these look outside the current administration (DATA-1)')->expect(Access::class)->toOnlyBeUsedIn([
    Members::class, RolePermissions::class, InvitationLinks::class, AssignOwner::class, PreviewOwner::class, CreateAdministration::class,
    LeaveAdministration::class, ConnectAgent::class, AgentConnections::class, ListAllAdministrations::class, ListMyAdministrations::class, Recovery::class,
]);

it('looks outside the current administration in these ways only (DATA-1)', function (): void {
    $methods = array_map(fn (ReflectionMethod $method): string => $method->getName(), new ReflectionClass(Access::class)->getMethods(ReflectionMethod::IS_PUBLIC));

    expect($methods)->toBe(['__construct', 'of', 'overview', 'find', 'lock', 'owners', 'add', 'makeOwner', 'suspendAll', 'remove']);
});

arch('only these reach invitations, which have no administration scope (DATA-1)')->expect(Invitation::class)
    ->toOnlyBeUsedIn([Invitations::class, InvitationLinks::class, RecoveryLinks::class, Install::class]);

arch('only these reach agent connections, which have no administration scope (DATA-1)')->expect(AgentConnection::class)->toOnlyBeUsedIn([AgentConnections::class, AgentEntrance::class]);

arch('only these reach installation rights (SEC-5)')->expect(GrantedRight::class)->toOnlyBeUsedIn([InstallationRights::class, Install::class]);

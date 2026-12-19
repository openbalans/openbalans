<?php

declare(strict_types=1);

use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Probes\AccountProbe;
use Openbalans\Platform\Actions\Probes\GuestProbe;
use Openbalans\Platform\Actions\Probes\InstallationProbe;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\NoCurrentAdministration;
use Openbalans\Platform\Installation\InstallationPermissions;
use Openbalans\Platform\Models\Membership;
use Openbalans\Platform\Runner\Permissions;
use Tests\Support\Actions\Probe;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNote;
use Tests\Support\Administrations\Note;
use Tests\Support\Installation\HasInstallation;

pest()->use(HasInstallation::class);

beforeEach(function (): void {
    $this->setUpInstallation();
    $this->allowGuests();
    $this->probe(fn (Changes $changes): Changes => $changes->of('installation', 1));
});

$guest = new Requester(RequesterKind::Guest, 'guest');

it('touches no administration data outside an administration, neither reading nor writing (DATA-1)', function (Closure $touch): void {
    $this->probe(function (Changes $changes) use ($touch): void {
        $changes->of('installation', 1);
        $touch();
    });

    foreach ([InstallationProbe::class => $this->eva, AccountProbe::class => $this->anna] as $action => $who) {
        expect(fn () => $this->askOutside($who, $action, ['id' => 1]))->toThrow(NoCurrentAdministration::class);
    }

    expect($this->securityLog()->pluck('result', 'action')->all())->toEqual(['probes.installation' => 'failed', 'probes.account' => 'failed']);
    $this->assertNoteOfBIsUntouched();
})->with([
    'read' => [fn () => Note::query()->get()],
    'read without scopes' => [fn () => Note::query()->withoutGlobalScopes()->first()],
    'count' => [fn () => Membership::query()->count()],
    'create' => [fn () => Note::query()->create(['body' => 'x'])],
    'update' => [fn () => Note::query()->update(['body' => 'x'])],
    'delete' => [fn () => Note::query()->toBase()->delete()],
]);

it('cannot pick an administration during an action outside one (DATA-1)', function (): void {
    $this->probe(fn () => $this->in($this->a, fn (): mixed => Note::query()->get()));

    expect(fn () => $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1]))->toThrow(LogicException::class, 'during an action');
});

it('keeps the administration empty for as long as the entrance lasts, and then restores it', function (): void {
    $current = app(CurrentAdministration::class);
    $current->set($this->a->id);

    app(Entrance::class)->enterInstallation(EntryPoint::Screen, $this->command(), function () use ($current): void {
        expect($current->find())->toBeNull()->and(fn () => $current->set($this->a->id))->toThrow(LogicException::class);
    });

    expect($current->id())->toBe($this->a->id);
});

it('refuses an action through the entrance of another scope, and logs that', function (): void {
    expect(fn () => $this->ask($this->eva, InstallationProbe::class, ['id' => 1]))->toThrow(LogicException::class, 'enterInstallation')
        ->and(fn () => $this->askOutside($this->anna, ReadNote::class, ['id' => $this->noteOfA->id]))->toThrow(NoCurrentAdministration::class)
        ->and($this->logged()->pluck('result', 'action')->all())->toBe(['probes.installation' => 'failed'])
        ->and($this->securityLog()->pluck('result', 'action')->all())->toBe(['notes.read' => 'failed']);
});

it('cannot nest an action of an administration in one outside it', function (): void {
    $this->probe(function (Changes $changes, Runner $runner): void {
        $changes->of('installation', 1);
        $runner->run(RenameNote::class, ['id' => 1, 'body' => 'x'], 'x');
    });

    expect(fn () => $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1]))->toThrow(NoCurrentAdministration::class);
});

it('asks for exactly the right of the action (SEC-5)', function (InstallationRight $right): void {
    $this->give($this->bram, $right);
    $allows = fn (InstallationRight $asked, Permission $permission): bool => app(Permissions::class)->allows(
        new Requester(RequesterKind::User, (string) $this->bram->id), null, new Operation('probes.x', $permission, scope: Scope::Installation, installationRight: $asked),
    );

    foreach (InstallationRight::cases() as $asked) {
        foreach ([Permission::Read, Permission::Manage] as $permission) {
            expect($allows($asked, $permission))->toBe($asked === $right);
        }
    }
})->with(InstallationRight::cases());

it('gives an installation right no access to an administration, and an owner none to the installation', function (): void {
    expect($this->refusal(fn () => $this->ask($this->eva, ReadNote::class, ['id' => $this->noteOfA->id]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->askOutside($this->anna, InstallationProbe::class, ['id' => 1]))->refusal)->toBe(Refused::FORBIDDEN);
});

it('logs an installation call without the right (SEC-5)', function (): void {
    $refused = $this->refusal(fn () => $this->askOutside($this->anna, InstallationProbe::class, ['id' => 1], reason: 'secret reason'));
    $row = $this->securityLog()->sole();

    expect([$refused->refusal, $refused->fields])->toBe([Refused::FORBIDDEN, []])
        ->and([$row->action, $row->requester, $row->result, $row->refusal, $row->reason, $row->subject_id])
        ->toBe(['probes.installation', "user:{$this->anna->id}", 'refused', 'forbidden', null, null])
        ->and($this->logged())->toHaveCount(0);
});

it('logs a call for an unknown administration, and tells the caller nothing (DATA-1)', function (): void {
    $answer = function (int $administration): array {
        $refused = $this->refusal(fn () => $this->ask($this->bram, ReadNote::class, ['id' => 1], administration: $administration));

        return [$refused->refusal, $refused->fields, $refused->getMessage(), $refused->getPrevious()];
    };

    expect($answer(999_999))->toBe($answer($this->b->id));
    $row = $this->securityLog()->sole();

    expect([$row->kind, $row->result, $row->refusal, $row->outcome, $row->subject_type, $row->subject_id, $row->requester])
        ->toBe(['access', 'refused', 'forbidden', 'unknown_administration', 'administration', '999999', "user:{$this->bram->id}"])
        ->and($this->logged())->toHaveCount(1);
});

it('logs a failure in an unknown administration too', function (): void {
    $this->grant(...Permission::cases());
    $this->probe(fn (): never => throw new RuntimeException('Failed on purpose.'));

    expect(fn () => $this->ask($this->bram, Probe::class, ['id' => 1], administration: 999_999))->toThrow(RuntimeException::class, 'Failed on purpose.')
        ->and($this->securityLog()->map(fn (stdClass $row): array => [$row->action, $row->result, $row->outcome, $row->subject_id])->all())->toBe([['notes.probe', 'failed', 'unknown_administration', '999999']]);
});

it('lets every person act on their own account, but nobody else (SEC-5)', function (Closure $requester, EntryPoint $entryPoint, bool $isAllowed): void {
    $ask = fn () => $this->askOutside($requester((string) $this->cas->id), AccountProbe::class, ['id' => 1], $entryPoint);

    $isAllowed
        ? expect($ask()->body)->toBe('probed')
        : expect($this->refusal($ask)->refusal)->toBe(Refused::FORBIDDEN);
})->with([
    'person' => [fn (string $id): Requester => new Requester(RequesterKind::User, $id), EntryPoint::Screen, true],
    'person who does not exist' => [fn (): Requester => new Requester(RequesterKind::User, '999999'), EntryPoint::Screen, false],
    'for another' => [fn (string $id): Requester => new Requester(RequesterKind::User, $id, new Requester(RequesterKind::User, '1')), EntryPoint::Screen, false],
    'API key' => [fn (string $id): Requester => new Requester(RequesterKind::ApiKey, 'key', new Requester(RequesterKind::User, $id)), EntryPoint::Api, false],
    'AI' => [fn (string $id): Requester => new Requester(RequesterKind::Ai, 'ai', new Requester(RequesterKind::User, $id)), EntryPoint::Mcp, false],
    'system' => [fn (): Requester => new Requester(RequesterKind::System, 'command'), EntryPoint::Command, false],
    'guest' => [fn (): Requester => new Requester(RequesterKind::Guest, 'guest'), EntryPoint::Screen, false],
]);

it('lets a guest do only what is on the list, and only on the screen', function () use ($guest): void {
    expect($this->askOutside($guest, GuestProbe::class, ['id' => 1])->body)->toBe('probed')
        ->and($this->refusal(fn () => $this->askOutside($guest, GuestProbe::class, ['id' => 1], EntryPoint::Api))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->askOutside($guest, GuestProbe::class, ['id' => 1], EntryPoint::Job))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->askOutside($guest, InstallationProbe::class, ['id' => 1]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->ask($guest, ReadNote::class, ['id' => $this->noteOfA->id]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->securityLog()->first()->requester)->toBe('guest:guest');
});

it('lets a guest do nothing by default', function () use ($guest): void {
    app()->forgetInstance(InstallationPermissions::class);
    app()->offsetUnset(InstallationPermissions::class);

    expect($this->refusal(fn () => $this->askOutside($guest, GuestProbe::class, ['id' => 1]))->refusal)->toBe(Refused::FORBIDDEN);
});

it('lets the system do only what is on the list, and gives a person none of that', function (Requester $requester, string $name, bool $isAllowed): void {
    expect(app(Permissions::class)->allows($requester, null, new Operation($name, Permission::Manage, scope: Scope::Installation)))->toBe($isAllowed);
})->with([
    'start' => [new Requester(RequesterKind::System, 'command'), 'installation.start', true],
    'assign an owner' => [new Requester(RequesterKind::System, 'command'), 'administrations.assign_owner', true],
    'look before assigning' => [new Requester(RequesterKind::System, 'command'), 'administrations.preview_owner', true],
    'something else' => [new Requester(RequesterKind::System, 'command'), 'administrations.create', false],
    'for a person' => [new Requester(RequesterKind::System, 'command', new Requester(RequesterKind::User, '1')), 'installation.start', false],
    'guest' => [$guest, 'installation.start', false],
    'person' => [new Requester(RequesterKind::User, '1'), 'installation.start', false],
]);

it('uses the list of a guest outside an administration only', function () use ($guest): void {
    $accept = new Operation('probes.guest', Permission::Manage);

    expect(app(Permissions::class)->allows($guest, $this->a->id, $accept))->toBeFalse();
});

it('lets the system in through a command only', function (): void {
    $this->grant(...Permission::cases());

    expect($this->askOutside($this->command(), InstallationProbe::class, ['id' => 1], EntryPoint::Command)->body)->toBe('probed');

    foreach ([EntryPoint::Screen, EntryPoint::Api, EntryPoint::Job] as $entryPoint) {
        expect($this->refusal(fn () => $this->askOutside($this->command(), InstallationProbe::class, ['id' => 1], $entryPoint))->refusal)->toBe(Refused::FORBIDDEN);
    }
});

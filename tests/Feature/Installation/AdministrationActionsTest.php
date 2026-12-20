<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Administrations\AdministrationList;
use Openbalans\Platform\Actions\Administrations\AdministrationOutput;
use Openbalans\Platform\Actions\Administrations\AdministrationSummary;
use Openbalans\Platform\Actions\Administrations\AssignOwner;
use Openbalans\Platform\Actions\Administrations\CreateAdministration;
use Openbalans\Platform\Actions\Administrations\CreatedAdministration;
use Openbalans\Platform\Actions\Administrations\CreateForOwner;
use Openbalans\Platform\Actions\Administrations\CurrentOwner;
use Openbalans\Platform\Actions\Administrations\ListAllAdministrations;
use Openbalans\Platform\Actions\Administrations\ListMyAdministrations;
use Openbalans\Platform\Actions\Administrations\MyAdministration;
use Openbalans\Platform\Actions\Administrations\MyAdministrations;
use Openbalans\Platform\Actions\Administrations\OwnerPreview;
use Openbalans\Platform\Actions\Administrations\Person;
use Openbalans\Platform\Actions\Administrations\PreviewOwner;
use Openbalans\Platform\Actions\Administrations\RenameAdministration;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Installation\InstallationRefusal;
use Openbalans\Platform\Actions\Members\ListMembers;
use Openbalans\Platform\Actions\Members\Purpose;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\Runner\FreshSignIn;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Installation\HasInstallation;
use Tests\Support\Members\NoFreshSignIn;

pest()->use(HasInstallation::class);

beforeEach(function (): void {
    $this->travelTo('2026-12-19 12:00:00 UTC');
    $this->setUpInstallation();
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $eva = new Requester(RequesterKind::User, (string) $this->eva->id);
    $anna = new Requester(RequesterKind::User, (string) $this->anna->id);

    SameEverywhere::prove(CreateAdministration::class, ['name' => 'Cafe C'], new AdministrationOutput(0, 'Cafe C'), generated: ['administration'], requester: $eva);
    SameEverywhere::prove(CreateForOwner::class, ['name' => 'Cafe D', 'ownerEmail' => 'frits@example.org'], new CreatedAdministration(0, 0, '', '2026-12-20T12:00:00Z'),
        generated: ['administration', 'invitation', 'token'], requester: $eva);
    SameEverywhere::prove(ListMyAdministrations::class, [], new MyAdministrations([new MyAdministration($this->a->id, 'Bakkerij A', Role::Owner)]), requester: $anna);
    SameEverywhere::prove(ListAllAdministrations::class, [], new AdministrationList([
        new AdministrationSummary($this->a->id, 'Bakkerij A', ['Anna'], 4), new AdministrationSummary($this->b->id, 'Garage B', [], 0),
    ], null), requester: $eva);
    SameEverywhere::prove(PreviewOwner::class, ['administration' => $this->a->id, 'email' => 'bram@example.org'], new OwnerPreview(
        'Bakkerij A', [new CurrentOwner($this->anna->id, 'Anna', false)], new Person($this->bram->id, 'Bram'), '2026-12-19', null,
    ), requester: $this->command());
    SameEverywhere::prove(AssignOwner::class, ['administration' => $this->a->id, 'email' => 'bram@example.org', 'user' => $this->bram->id], new AdministrationOutput($this->a->id, 'Bakkerij A'), 'Owner cannot be reached', requester: $this->command());

    app(CurrentAdministration::class)->set($this->a->id);
    SameEverywhere::prove(RenameAdministration::class, ['name' => 'Bakkerij Z'], new AdministrationOutput($this->a->id, 'Bakkerij Z'));
});

it('creates an administration together with its first owner', function (): void {
    $output = $this->askOutside($this->eva, CreateAdministration::class, ['name' => 'Cafe C', 'currency' => 'EUR']);
    $row = $this->securityLog()->sole();

    expect(DB::table('administrations')->where('id', $output->administration)->get(['name', 'base_currency'])->map(fn (stdClass $row): array => (array) $row)->all())->toBe([['name' => 'Cafe C', 'base_currency' => 'EUR']])
        ->and($this->storedRole($this->eva, $output->administration))->toBe('owner')
        ->and((int) DB::table('memberships')->where('administration_id', $output->administration)->value('granted_by'))->toBe($this->eva->id)
        ->and([$row->action, $row->subject_type, $row->subject_id])->toBe(['administrations.create', 'administration', (string) $output->administration])
        ->and(json_decode((string) $row->changes, true))->toBe(['base_currency' => ['old' => null, 'new' => 'EUR'], 'owner' => ['old' => null, 'new' => $this->eva->id]])
        ->and($this->ask($this->eva, ListMembers::class, administration: $output->administration)->members)->toHaveCount(1);
});

it('creates both or nothing', function (string $action, array $input): void {
    Exceptions::fake();
    SecurityEvent::creating(fn (): never => throw new RuntimeException('The log is full.'));
    $count = fn (): array => array_map(fn (string $table): int => DB::table($table)->count(), ['administrations', 'memberships', 'invitations']);
    $before = $count();

    expect(fn () => $this->askOutside($this->eva, $action, ['name' => 'Cafe C', ...$input]))->toThrow(RuntimeException::class)
        ->and($count())->toBe($before);
})->with(['own' => [CreateAdministration::class, []], 'for another' => [CreateForOwner::class, ['ownerEmail' => 'frits@example.org']]]);

it('gives whoever creates an administration for another no access to it', function (): void {
    $output = $this->askOutside($this->eva, CreateForOwner::class, ['name' => 'Cafe C', 'ownerEmail' => 'frits@example.org']);

    expect(DB::table('memberships')->where('administration_id', $output->administration)->count())->toBe(0)
        ->and($output->token)->toMatch('/^[0-9a-f]{64}$/')
        ->and($this->refusal(fn () => $this->ask($this->eva, ListMembers::class, administration: $output->administration))->refusal)->toBe(Refused::FORBIDDEN)
        ->and(json_decode((string) $this->securityLog()->first()->changes, true)['invitation'])->toBe(['old' => null, 'new' => $output->invitation])
        ->and(json_encode($this->securityLog()))->not->toContain('frits')->not->toContain($output->token);
});

it('refuses an unknown currency, one that cannot have a ledger yet and an address that is none, and creates nothing', function (string $action, array $input, array $fields): void {
    $refused = $this->refusal(fn () => $this->askOutside($this->eva, $action, ['name' => 'Cafe C', ...$input]));

    expect([$refused->refusal, $refused->fields])->toBe([Refused::INVALID_INPUT, $fields])
        ->and(DB::table('administrations')->count())->toBe(2);
})->with([
    'currency' => [CreateAdministration::class, ['currency' => 'XQQ'], ['currency' => 'invalid']],
    'currency for another' => [CreateForOwner::class, ['ownerEmail' => 'frits@example.org', 'currency' => 'XQQ'], ['currency' => 'invalid']],
    'other currency than the euro' => [CreateAdministration::class, ['currency' => 'USD'], ['currency' => 'not_supported']],
    'other currency for another' => [CreateForOwner::class, ['ownerEmail' => 'frits@example.org', 'currency' => 'USD'], ['currency' => 'not_supported']],
    'address' => [CreateForOwner::class, ['ownerEmail' => 'nobody'], ['ownerEmail' => 'invalid']],
    'no address' => [CreateForOwner::class, [], ['ownerEmail' => 'required']],
]);

it('needs a person on the screen with a fresh sign-in only when it makes somebody else an owner (MCP-3, SEC-3)', function (): void {
    $input = ['name' => 'Cafe C', 'ownerEmail' => 'frits@example.org'];
    expect($this->refusal(fn () => $this->askOutside($this->eva, CreateForOwner::class, $input, EntryPoint::Api))->refusal)->toBe(Refused::NEEDS_CONFIRMATION);

    app()->instance(FreshSignIn::class, new NoFreshSignIn);
    expect($this->refusal(fn () => $this->askOutside($this->eva, CreateForOwner::class, $input))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN)
        ->and($this->askOutside($this->eva, CreateAdministration::class, ['name' => 'Cafe C'])->name)->toBe('Cafe C');
});

it('needs the right to create administrations, not to manage the installation', function (): void {
    $this->give($this->bram, InstallationRight::ManageInstallation);

    expect($this->refusal(fn () => $this->askOutside($this->bram, CreateAdministration::class, ['name' => 'Cafe C']))->refusal)->toBe(Refused::FORBIDDEN);
});

it('renames its own administration only (DATA-1, AUD-1)', function (): void {
    $this->ask($this->bram, RenameAdministration::class, ['name' => 'Bakkerij Z']);

    expect(DB::table('administrations')->orderBy('id')->pluck('name')->all())->toBe(['Bakkerij Z', 'Garage B'])
        ->and(json_decode((string) $this->logged()->sole()->changes, true))->toBe(['name' => ['old' => 'Bakkerij A', 'new' => 'Bakkerij Z']])
        ->and($this->refusal(fn () => $this->ask($this->cas, RenameAdministration::class, ['name' => 'x']))->refusal)->toBe(Refused::FORBIDDEN);
});

it('lists only the administrations where the person has access now (DATA-1)', function (): void {
    $this->enroll($this->b, $this->bram, Role::Viewer, ['suspended_at' => '2026-12-19 12:00:00']);
    $list = fn ($who): array => array_map(fn (MyAdministration $own): array => [$own->name, $own->role], $this->askOutside($who, ListMyAdministrations::class)->administrations);

    expect($list($this->bram))->toBe([['Bakkerij A', Role::Bookkeeper]])
        ->and($list($this->eva))->toBe([]);
});

it('shows an administrator the number, the name, the owners and the number of members, and nothing else', function (): void {
    $this->enroll($this->b, $this->bram, Role::Owner);
    $this->enroll($this->b, $this->anna, Role::Owner, ['suspended_at' => '2026-12-19 12:00:00']);

    expect(array_map(get_object_vars(...), $this->askOutside($this->eva, ListAllAdministrations::class)->administrations))->toBe([
        ['administration' => $this->a->id, 'name' => 'Bakkerij A', 'owners' => ['Anna'], 'members' => 4],
        ['administration' => $this->b->id, 'name' => 'Garage B', 'owners' => ['Bram'], 'members' => 2],
    ]);
});

it('lists all administrations in pages', function (): void {
    DB::table('administrations')->insert(array_fill(0, 50, ['name' => 'Cafe C']));
    $first = $this->askOutside($this->eva, ListAllAdministrations::class);
    $second = $this->askOutside($this->eva, ListAllAdministrations::class, ['after' => $first->next]);

    expect($first->administrations)->toHaveCount(50)->and($second->administrations)->toHaveCount(2)->and($second->next)->toBeNull();
});

it('renames with the old name that nobody can change meanwhile (AUD-1)', function (): void {
    DB::enableQueryLog();
    $this->ask($this->anna, RenameAdministration::class, ['name' => 'Bakkerij Z']);
    DB::disableQueryLog();
    $lock = ['pgsql' => 'for no key update', 'mysql' => 'for update', 'mariadb' => 'for update', 'sqlsrv' => 'updlock', 'sqlite' => 'select'][DB::getDriverName()];

    expect(collect(DB::getQueryLog())->pluck('query')->first(fn (string $query): bool => preg_match('/^select .* from ["`\\[]administrations/', $query) === 1))->toContain($lock);
});

it('assigns an owner, whatever the membership was before (AUD-1)', function (Closure $prepare): void {
    $prepare->call($this);
    $this->askOutside($this->command(), AssignOwner::class, ['administration' => $this->a->id, 'email' => ' Frits@example.org ', 'user' => $this->frits->id], EntryPoint::Command, 'Owner passed away');
    $row = $this->securityLog()->sole();
    $stored = DB::table('memberships')->where('user_id', $this->frits->id)->sole();

    expect([$stored->role, $stored->purpose, $stored->expires_at, $stored->suspended_at, $stored->granted_by])->toBe(['owner', 'member', null, null, null])
        ->and($stored->created_at)->not->toBeNull()
        ->and($this->storedRole($this->anna))->toBe('owner')
        ->and([$row->subject_type, $row->subject_id, $row->reason, $row->requester, $row->entry_point])->toBe(['administration', (string) $this->a->id, 'Owner passed away', 'system:command', 'command'])
        ->and(json_decode((string) $row->changes, true))->toBe(['owner' => ['old' => (string) $this->anna->id, 'new' => (string) $this->frits->id]])
        ->and(json_encode($row))->not->toContain('example.org');
})->with([
    'no member' => [function (): void {
        $this->frits = $this->person('Frits');
    }],
    'suspended support' => [function (): void {
        $this->enroll($this->a, $this->frits = $this->person('Frits'), Role::Viewer, ['purpose' => Purpose::Support, 'expires_at' => '2026-12-18 12:00:00', 'suspended_at' => '2026-12-19 12:00:00', 'granted_by' => $this->anna->id]);
    }],
]);

it('shows suspended owners too, marked, before and in the log (AUD-1)', function (): void {
    $this->enroll($this->a, $this->eva, Role::Owner, ['suspended_at' => '2026-12-19 12:00:00']);
    $input = ['administration' => $this->a->id, 'email' => 'bram@example.org'];
    $preview = $this->askOutside($this->command(), PreviewOwner::class, $input, EntryPoint::Command);
    $this->askOutside($this->command(), AssignOwner::class, [...$input, 'user' => $preview->person->user], EntryPoint::Command, 'Invented');

    expect($preview->owners)->toEqual([new CurrentOwner($this->anna->id, 'Anna', false), new CurrentOwner($this->eva->id, 'Eva', true)])
        ->and(json_decode((string) $this->securityLog()->last()->changes, true)['owner'])
        ->toBe(['old' => "{$this->anna->id},{$this->eva->id} (suspended)", 'new' => (string) $this->bram->id]);
});

it('refuses to assign an owner when the address belongs to another account by now', function (): void {
    $input = ['administration' => $this->a->id, 'email' => 'bram@example.org', 'user' => $this->cas->id];

    expect($this->refusal(fn () => $this->askOutside($this->command(), AssignOwner::class, $input, EntryPoint::Command, 'Invented'))->refusal)->toBe(InstallationRefusal::OTHER_USER)
        ->and($this->storedRole($this->bram))->toBe('bookkeeper')->and($this->storedRole($this->cas))->toBe('preparer');
});

it('refuses to assign an owner without a reason, and for what does not exist', function (array $input, ?string $reason, string $refusal): void {
    $refused = $this->refusal(fn () => $this->askOutside($this->command(), AssignOwner::class, ['administration' => $this->a->id, 'email' => 'bram@example.org', 'user' => $this->bram->id, ...$input], EntryPoint::Command, $reason));

    expect($refused->refusal)->toBe($refusal)->and($this->storedRole($this->bram))->toBe('bookkeeper');
})->with([
    'no reason' => [[], null, Refused::INVALID_INPUT],
    'unknown administration' => [['administration' => 999_999], 'Reason', Refused::NOT_FOUND],
    'unknown address' => [['email' => 'nobody@example.org'], 'Reason', Refused::NOT_FOUND],
    'no address' => [['email' => 'nobody'], 'Reason', Refused::INVALID_INPUT],
]);

it('lets nobody in the app assign an owner, not even an administrator', function (): void {
    expect($this->refusal(fn () => $this->askOutside($this->eva, AssignOwner::class, ['administration' => $this->a->id, 'email' => 'eva@example.org', 'user' => $this->eva->id], reason: 'x'))->refusal)->toBe(Refused::FORBIDDEN);
});

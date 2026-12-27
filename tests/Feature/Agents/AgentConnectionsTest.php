<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\Account\ViewAccount;
use Openbalans\Core\Actions\Administrations\Person;
use Openbalans\Core\Actions\Agents\AgentList;
use Openbalans\Core\Actions\Agents\AgentPerson;
use Openbalans\Core\Actions\Agents\AgentRefusal;
use Openbalans\Core\Actions\Agents\AgentSummary;
use Openbalans\Core\Actions\Agents\ConnectAgent;
use Openbalans\Core\Actions\Agents\ConnectedAgent;
use Openbalans\Core\Actions\Agents\DisconnectAgent;
use Openbalans\Core\Actions\Agents\DisconnectedAgent;
use Openbalans\Core\Actions\Agents\ListAgents;
use Openbalans\Core\Actions\Agents\PreviewAgentPerson;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Installation\InstallationPermissions;
use Openbalans\Core\Runner\Definition;
use Openbalans\Core\Runner\FreshSignIn;
use Tests\Support\Actions\ActionClasses;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Agents\HasAgents;
use Tests\Support\Members\NoFreshSignIn;

pest()->use(HasAgents::class);

beforeEach(function (): void {
    $this->setUpAgents();
    $this->travelTo('2026-12-27 12:00:00');
});

it('connects an agent of an owner and shows its token once, storing only a hash (MCP-2, HOST-2)', function (): void {
    $connected = $this->connect($this->anna, propose: true);
    $row = DB::table('agent_connections')->sole();

    expect($connected->token)->toStartWith('obagent_')->toHaveLength(72)
        ->and([$connected->administration, $connected->label, $connected->permissions])->toBe([$this->a->id, 'Invented agent', ['read', 'propose']])
        ->and($row->token_hash)->toBe(hash('sha256', $connected->token))
        ->and(json_encode(DB::table('agent_connections')->get()).json_encode($this->securityLog()))->not->toContain($connected->token)
        ->and([(int) $row->user_id, (int) $row->administration_id, $row->extension, (bool) $row->may_propose, $row->revoked_at])
        ->toBe([$this->anna->id, $this->a->id, self::LINK, true, null]);
});

it('logs connecting in the security log, kept like access (AUD-1)', function (): void {
    $connected = $this->connect($this->anna, propose: true);
    $row = $this->securityLog()->last();

    expect([$row->action, $row->subject_type, $row->subject_id, $row->kind, $row->delete_after])->toBe(['agents.connect', 'agent_connection', (string) $connected->id, 'access', null])
        ->and(json_decode($row->changes, true))->toBe([
            'administration' => ['old' => null, 'new' => $this->a->id], 'label' => ['old' => null, 'new' => 'Invented agent'], 'extension' => ['old' => null, 'new' => self::LINK],
            'permissions' => ['old' => null, 'new' => 'read,propose'],
        ]);
});

it('lets a member connect an agent that only reads, and only an owner one that proposes (MCP-2)', function (string $who, bool $propose, ?string $refusal): void {
    $outcome = rescue(fn (): ConnectedAgent => $this->connect($this->{$who}, $propose), fn (Refused $refused): string => $refused->refusal, report: false);

    expect($outcome instanceof ConnectedAgent ? null : $outcome)->toBe($refusal);
})->with([
    'viewer reads' => ['dina', false, null],
    'bookkeeper reads' => ['bram', false, null],
    'bookkeeper proposes' => ['bram', true, AgentRefusal::OWNER_ONLY],
    'owner proposes' => ['anna', true, null],
    'stranger reads' => ['eva', false, Refused::NOT_FOUND],
]);

it('stores no grant to post, until an action to submit for posting gives it a meaning (ADR-0006), and needs the package of an extension', function (): void {
    $input = ['administration' => $this->a->id, 'label' => 'Invented agent', 'extension' => self::LINK];

    expect($this->refusal(fn () => $this->askOutside($this->anna, ConnectAgent::class, [...$input, 'post' => true]))->fields)->toBe(['post' => 'unknown'])
        ->and($this->refusal(fn () => $this->askOutside($this->anna, ConnectAgent::class, [...$input, 'extension' => 'not a package']))->fields)->toBe(['extension' => 'invalid'])
        ->and(DB::table('agent_connections')->count())->toBe(0);
});

it('refuses a suspended member, and an administration that does not exist, alike (DATA-1)', function (): void {
    DB::table('memberships')->where('user_id', $this->dina->id)->update(['suspended_at' => '2026-12-19 12:00:00']);

    expect($this->refusal(fn () => $this->connect($this->dina))->refusal)->toBe(Refused::NOT_FOUND)
        ->and($this->refusal(fn () => $this->connect($this->anna, administration: 999_999))->refusal)->toBe(Refused::NOT_FOUND)
        ->and(DB::table('agent_connections')->count())->toBe(0);
});

it('needs a fresh sign-in and confirmation on the screen to connect (MCP-3, SEC-3)', function (): void {
    app()->instance(FreshSignIn::class, new NoFreshSignIn);
    $input = ['administration' => $this->a->id, 'label' => 'Invented agent', 'extension' => self::LINK];

    expect($this->refusal(fn () => $this->askOutside($this->anna, ConnectAgent::class, $input))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN);

    $this->signInFreshly();

    expect($this->refusal(fn () => $this->askOutside($this->anna, ConnectAgent::class, $input, EntryPoint::Api))->refusal)->toBe(Refused::NEEDS_CONFIRMATION)
        ->and(DB::table('agent_connections')->count())->toBe(0);
});

it('lists the own connections that still work, and revokes one (MCP-2)', function (): void {
    $first = $this->connect($this->anna, propose: true);
    $second = $this->connect($this->anna, label: 'Second agent');
    $this->connect($this->bram);
    $this->travel(5)->minutes();
    $this->askOutside($this->anna, DisconnectAgent::class, ['agent' => $second->id]);
    $revoked = json_decode($this->securityLog()->last()->changes, true);

    expect($this->askOutside($this->anna, ListAgents::class)->agents)->toEqual([
        new AgentSummary($first->id, $this->a->id, 'Bakkerij A', 'Invented agent', self::LINK, ['read', 'propose'], '2026-12-27T12:00:00Z', null),
    ])
        ->and(DB::table('agent_connections')->where('id', $second->id)->value('revoked_at'))->not->toBeNull()
        ->and($revoked)->toBe(['is_revoked' => ['old' => false, 'new' => true]]);
});

it('revokes only an own connection that still works', function (): void {
    $bram = $this->connect($this->bram);
    $anna = $this->connect($this->anna);
    $this->askOutside($this->anna, DisconnectAgent::class, ['agent' => $anna->id]);

    expect($this->refusal(fn () => $this->askOutside($this->anna, DisconnectAgent::class, ['agent' => $bram->id]))->refusal)->toBe(Refused::NOT_FOUND)
        ->and($this->refusal(fn () => $this->askOutside($this->anna, DisconnectAgent::class, ['agent' => $anna->id]))->refusal)->toBe(Refused::NOT_FOUND)
        ->and(DB::table('agent_connections')->where('id', $bram->id)->value('revoked_at'))->toBeNull();
});

it('refuses AI, API keys and other people (MCP-2, SEC-5)', function (Closure $requester, EntryPoint $entryPoint): void {
    $connection = $this->connect($this->anna);
    $requester = $requester($this->anna->id);

    foreach ([[ConnectAgent::class, ['administration' => $this->a->id, 'label' => 'x']], [ListAgents::class, []], [DisconnectAgent::class, ['agent' => $connection->id]]] as [$action, $input]) {
        expect($this->refusal(fn () => $this->askOutside($requester, $action, $input, $entryPoint))->refusal)->toBe(Refused::FORBIDDEN);
    }
})->with([
    'AI for the owner' => [fn (int $id): Requester => new Requester(RequesterKind::Ai, "agent-{$id}", new Requester(RequesterKind::User, (string) $id)), EntryPoint::Mcp],
    'API key for the owner' => [fn (int $id): Requester => new Requester(RequesterKind::ApiKey, 'key', new Requester(RequesterKind::User, (string) $id)), EntryPoint::Api],
    'system for the owner on the screen' => [fn (int $id): Requester => new Requester(RequesterKind::System, 'command', new Requester(RequesterKind::User, (string) $id)), EntryPoint::Screen],
    'owner for another' => [fn (int $id): Requester => new Requester(RequesterKind::User, (string) $id, new Requester(RequesterKind::User, '999999')), EntryPoint::Screen],
]);

it('lets the system act for a person in a command, only to connect and disconnect (ADR-0018)', function (): void {
    $system = new Requester(RequesterKind::System, 'command', new Requester(RequesterKind::User, (string) $this->anna->id));
    app()->instance(FreshSignIn::class, new NoFreshSignIn);
    $connected = $this->askOutside($system, ConnectAgent::class, ['administration' => $this->a->id, 'label' => 'Via the server', 'extension' => self::LINK, 'propose' => true], EntryPoint::Command);

    expect(DB::table('agent_connections')->where('id', $connected->id)->value('user_id'))->toEqual($this->anna->id)
        ->and([$this->securityLog()->last()->requester, $this->securityLog()->last()->on_behalf_of])->toBe(['system:command', "user:{$this->anna->id}"])
        ->and($this->refusal(fn () => $this->askOutside($system, ListAgents::class, [], EntryPoint::Command))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->askOutside($system, ViewAccount::class, [], EntryPoint::Command))->refusal)->toBe(Refused::FORBIDDEN);

    $this->askOutside($system, DisconnectAgent::class, ['agent' => $connected->id], EntryPoint::Command);
    expect(DB::table('agent_connections')->where('id', $connected->id)->value('revoked_at'))->not->toBeNull();
});

it('lets the system act for a person only while that person may act (SEC-5)', function (): void {
    DB::table('people')->where('id', $this->anna->id)->update(['blocked_at' => '2026-12-19 12:00:00']);
    $system = new Requester(RequesterKind::System, 'command', new Requester(RequesterKind::User, (string) $this->anna->id));

    expect($this->refusal(fn () => $this->askOutside($system, ConnectAgent::class, ['administration' => $this->a->id, 'label' => 'x'], EntryPoint::Command))->refusal)->toBe(Refused::FORBIDDEN);
});

it('shows the system a person with the agents they connected', function (): void {
    $connected = $this->connect($this->anna);
    $preview = $this->askOutside($this->command(), PreviewAgentPerson::class, ['email' => 'ANNA@example.org'], EntryPoint::Command);

    expect($preview->person)->toEqual(new Person($this->anna->id, 'Anna'))
        ->and(array_map(fn (AgentSummary $agent): int => $agent->id, $preview->agents))->toBe([$connected->id])
        ->and($this->refusal(fn () => $this->askOutside($this->anna, PreviewAgentPerson::class, ['email' => 'anna@example.org']))->refusal)->toBe(Refused::FORBIDDEN);
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $anna = new Requester(RequesterKind::User, (string) $this->anna->id);

    SameEverywhere::prove(ConnectAgent::class, ['administration' => $this->a->id, 'label' => 'Invented agent', 'extension' => self::LINK, 'propose' => true], new ConnectedAgent(
        0, $this->a->id, 'Invented agent', self::LINK, ['read', 'propose'], '',
    ), generated: ['id', 'token'], requester: $anna);
    $this->signInFreshly();
    $connected = $this->askOutside($this->anna, ConnectAgent::class, ['administration' => $this->a->id, 'label' => 'Invented agent', 'extension' => self::LINK]);
    $summary = new AgentSummary($connected->id, $this->a->id, 'Bakkerij A', 'Invented agent', self::LINK, ['read'], '2026-12-27T12:00:00Z', null);

    SameEverywhere::prove(ListAgents::class, [], new AgentList([$summary]), requester: $anna);
    SameEverywhere::prove(DisconnectAgent::class, ['agent' => $connected->id], new DisconnectedAgent($connected->id), requester: $anna);
    SameEverywhere::prove(PreviewAgentPerson::class, ['email' => 'anna@example.org'], new AgentPerson(new Person($this->anna->id, 'Anna'), [$summary]), requester: $this->command());
});

it('lets the system act for a person in exactly this (SEC-5, ADR-0018)', function (): void {
    $permissions = app(InstallationPermissions::class);
    $allowed = function (Requester $requester) use ($permissions): array {
        $operations = array_map(fn (string $action): Operation => Definition::of($action)->operation, ActionClasses::in(ActionClasses::directories(dirname(__DIR__, 3))));
        $names = array_map(fn (Operation $operation): string => $operation->name, array_filter($operations, fn (Operation $operation): bool => $permissions->allows($requester, $operation)));
        sort($names);

        return $names;
    };
    $for = fn (RequesterKind $kind, RequesterKind $person = RequesterKind::User): Requester => new Requester($kind, 'x', new Requester($person, (string) $this->anna->id));

    expect($allowed($for(RequesterKind::System)))->toBe(['agents.connect', 'agents.disconnect'])
        ->and($allowed($for(RequesterKind::ApiKey)))->toBe([])
        ->and($allowed($for(RequesterKind::User)))->toBe([])
        ->and($allowed($for(RequesterKind::System, RequesterKind::ApiKey)))->toBe([]);
});

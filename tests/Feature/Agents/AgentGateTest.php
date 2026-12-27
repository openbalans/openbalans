<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Openbalans\Core\Actions\Agents\DisconnectAgent;
use Openbalans\Core\Actions\Extensions\DisableExtension;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Contracts\Agents\AgentGate;
use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Extensions\ExtensionServiceProvider;
use Openbalans\Core\Trace;
use Tests\Support\Agents\HasAgents;
use Tests\Support\Agents\Link\Extension;
use Tests\Support\Agents\ReadAsAgent;

pest()->use(HasAgents::class);

beforeEach(function (): void {
    $this->setUpAgents();
    $this->offerNotes();
    $this->turnOn(self::LINK);
});

it('acts as the agent: AI for its person, in its administration, through MCP and the extension (AI-3, AUD-1)', function (): void {
    $connected = $this->connect($this->anna, propose: true);

    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertOk()->assertJson(['output' => ['body' => 'from A'], 'session' => false]);
    $this->callAgent($connected->token, 'propose', ['body' => 'proposal'])->assertOk()->assertJsonPath('output.body', 'proposal');

    expect($this->logged()->map(fn (object $row): array => [(int) $row->administration_id, $row->requester, $row->on_behalf_of, $row->entry_point, $row->extension])->unique()->values()->all())
        ->toBe([[$this->a->id, "ai:agent-{$connected->id}", "user:{$this->anna->id}", 'mcp', self::LINK]]);
});

it('keeps an agent within what its connection grants: reading unless the owner turned on more (MCP-2)', function (): void {
    $connected = $this->connect($this->anna);

    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertJsonPath('output.body', 'from A');
    $this->callAgent($connected->token, 'propose', ['body' => 'proposal'])->assertExactJson(['refusal' => 'forbidden']);

    expect(DB::table('notes')->where('body', 'proposal')->exists())->toBeFalse();
});

it('never lets an agent post or manage, whatever the extension may (AI-1, ADR-0006)', function (): void {
    Extension::$capabilities = Capability::cases();
    $this->turnOn(self::LINK);
    $connected = $this->connect($this->anna, propose: true);

    $this->callAgent($connected->token, 'post', ['id' => $this->noteOfA->id, 'body' => 'changed'])->assertExactJson(['refusal' => 'forbidden']);

    expect($this->bodyOfA())->toBe('from A');
});

it('refuses an action that is no tool for agents, such as the names of members (MCP-6)', function (): void {
    $connected = $this->connect($this->anna, propose: true);

    $this->callAgent($connected->token, 'members')->assertExactJson(['refusal' => 'forbidden']);
});

it('lets proposing lapse while the person is no owner, also as bookkeeper (MCP-2)', function (): void {
    $connected = $this->connect($this->anna, propose: true);
    $this->enroll($this->a, $this->person('Otto'), Role::Owner);
    DB::table('memberships')->where('user_id', $this->anna->id)->where('administration_id', $this->a->id)->update(['role' => 'bookkeeper']);

    $this->callAgent($connected->token, 'propose', ['body' => 'proposal'])->assertExactJson(['refusal' => 'forbidden']);
    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertJsonPath('output.body', 'from A');

    DB::table('memberships')->where('user_id', $this->anna->id)->where('administration_id', $this->a->id)->update(['role' => 'owner']);
    $this->callAgent($connected->token, 'propose', ['body' => 'proposal'])->assertJsonPath('output.body', 'proposal');
});

it('gives the least of the connection and what the person may do now, from the next call on (ADR-0007, DATA-2)', function (): void {
    $connected = $this->connect($this->anna, propose: true);
    DB::table('memberships')->where('user_id', $this->anna->id)->where('administration_id', $this->a->id)->update(['role' => 'viewer']);

    $this->callAgent($connected->token, 'propose', ['body' => 'proposal'])->assertExactJson(['refusal' => 'forbidden']);
    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertJsonPath('output.body', 'from A');

    DB::table('memberships')->where('user_id', $this->anna->id)->where('administration_id', $this->a->id)->update(['suspended_at' => '2026-12-19 12:00:00']);
    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'forbidden']);
});

it('stays within what the extension declared and was approved (ADR-0017)', function (): void {
    $connected = $this->connect($this->anna, propose: true);
    Extension::$capabilities = [Capability::Read];

    $this->callAgent($connected->token, 'propose', ['body' => 'proposal'])->assertExactJson(['refusal' => 'forbidden']);
});

it('stays in the administration of its connection (DATA-1)', function (): void {
    $connected = $this->connect($this->anna);
    $this->enroll($this->b, $this->anna, Role::Owner);

    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfB->id])->assertExactJson(['refusal' => 'not_found']);
});

it('stops working from the next call after revoking (DATA-2)', function (): void {
    $connected = $this->connect($this->anna);
    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertJsonPath('output.body', 'from A');

    $this->askOutside($this->anna, DisconnectAgent::class, ['agent' => $connected->id]);

    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'unknown_agent']);
});

it('refuses an unknown token, and one of a blocked person, alike (SEC-5)', function (): void {
    $connected = $this->connect($this->anna);
    DB::table('people')->where('id', $this->anna->id)->update(['blocked_at' => '2026-12-19 12:00:00']);

    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'unknown_agent']);
    $this->callAgent('obagent_'.str_repeat('0', 64), 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'unknown_agent']);
    $this->callAgent('', 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'unknown_agent']);
    $this->callAgent(str_repeat('x', 5000), 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'unknown_agent']);

    expect($this->logged())->toHaveCount(0);
});

it('brakes an IP address after 20 unknown tokens in 15 minutes, but never a valid one (ADR-0010, ADR-0018)', function (): void {
    $connected = $this->connect($this->anna);

    foreach (range(1, 20) as $try) {
        $this->callAgent("obagent_wrong{$try}", 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'unknown_agent']);
    }

    $brake = fn (): mixed => DB::table('sign_in_brakes')->where('id', 'like', 'ip:agent:%')->value('failures');
    $before = $brake();
    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertJsonPath('output.body', 'from A');
    $this->callAgent('obagent_wrong21', 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'too_many_tries']);

    expect($brake())->toBe($before);
    $this->travel(15)->minutes();
    $this->callAgent('obagent_wrong22', 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'unknown_agent']);
});

it('brakes one connection after 60 calls in a minute, and no other (ADR-0018, ADR-0019)', function (): void {
    $busy = $this->connect($this->anna);
    $other = $this->connect($this->anna, label: 'Other');

    foreach (range(1, 60) as $call) {
        $this->callAgent($busy->token, 'read', ['id' => $this->noteOfA->id])->assertJsonPath('output.body', 'from A');
    }

    $this->callAgent($busy->token, 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'too_many_tries']);
    $this->callAgent($other->token, 'read', ['id' => $this->noteOfA->id])->assertJsonPath('output.body', 'from A');
    $this->travel(61)->seconds();
    $this->callAgent($busy->token, 'read', ['id' => $this->noteOfA->id])->assertJsonPath('output.body', 'from A');
});

it('lets a token in only through the extension it was connected for (ADR-0018)', function (): void {
    $connected = $this->connect($this->anna, extension: 'openbalans/mcp');

    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertExactJson(['refusal' => 'unknown_agent']);
});

it('leaves the extension out of the trace after its request (ADR-0017)', function (): void {
    $connected = $this->connect($this->anna);
    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertOk();

    expect(app(Trace::class)->extension())->toBeNull();
});

it('gives a job of an agent its requester and extension, and refuses it once revoked (QUE-2, DATA-2)', function (): void {
    config(['queue.default' => 'database']);
    ReadAsAgent::$seen = [];
    $connected = $this->connect($this->anna);
    $this->callAgent($connected->token, 'later', ['id' => $this->noteOfA->id])->assertExactJson(['dispatched' => true]);
    $this->callAgent($connected->token, 'later', ['id' => $this->noteOfA->id])->assertExactJson(['dispatched' => true]);
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertSuccessful();
    $this->askOutside($this->anna, DisconnectAgent::class, ['agent' => $connected->id]);
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertSuccessful();
    $agent = ['requester' => "ai:agent-{$connected->id}", 'on_behalf_of' => "user:{$this->anna->id}", 'extension' => self::LINK, 'entry_point' => 'job'];

    expect(ReadAsAgent::$seen)->toBe([[...$agent, 'outcome' => 'from A'], [...$agent, 'outcome' => 'forbidden']]);
});

it('remembers when an agent was last used', function (): void {
    $this->travelTo('2026-12-27 12:00:00');
    $connected = $this->connect($this->anna);
    $this->travelTo('2026-12-27 13:00:00');
    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id]);

    expect((string) DB::table('agent_connections')->value('last_used_at'))->toStartWith('2026-12-27 13:00:00');
});

it('is not there while the extension is off', function (): void {
    $connected = $this->connect($this->anna);
    $this->askOutside($this->eva, DisableExtension::class, ['package' => self::LINK]);

    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertNotFound();
});

it('works only inside a route of an extension (ADR-0018)', function (): void {
    $connected = $this->connect($this->anna);

    expect(fn (): mixed => app(AgentGate::class)->enter($connected->token, fn (): null => null))->toThrow(LogicException::class);
});

it('answers on stateless routes without session or CSRF token, and refuses those that leave the group or gate, or get a session (ADR-0018)', function (): void {
    Exceptions::fake();
    app()->register(ExtensionServiceProvider::class, force: true);
    $connected = $this->connect($this->anna);

    $this->callAgent($connected->token, 'read', ['id' => $this->noteOfA->id])->assertOk()->assertCookieMissing(config('session.cookie'));
    $this->postJson('/extensions/openbalans--example-link/without-gate')->assertNotFound();
    $this->postJson('/extensions/openbalans--example-link/without-stateless')->assertNotFound();
    $this->postJson('/extensions/openbalans--example-link/with-session')->assertNotFound();
    $this->postJson('/extensions/openbalans--example-link/with-visitor')->assertNotFound();
    $this->postJson('/outside-the-link')->assertNotFound();
    Exceptions::assertReported(fn (LogicException $exception): bool => str_contains($exception->getMessage(), self::LINK));
});

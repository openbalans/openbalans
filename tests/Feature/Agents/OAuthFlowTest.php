<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\Administrations\AdministrationOutput;
use Openbalans\Core\Actions\Agents\AgentAdministrations;
use Openbalans\Core\Actions\Agents\GrantAgent;
use Openbalans\Core\Actions\Agents\GrantedAgent;
use Openbalans\Core\Actions\Agents\ListAgentAdministrations;
use Openbalans\Core\Actions\Extensions\DisableExtension;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Runner\FreshSignIn;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Agents\UsesOAuth;
use Tests\Support\Members\NoFreshSignIn;

pest()->use(UsesOAuth::class);

beforeEach(function (): void {
    $this->setUpOAuth();
    $this->connections = fn (): int => DB::table('agent_connections')->count();
});

it('connects a client end to end, whose access token then calls a tool (MCP authorization, ADR-0018)', function (): void {
    $client = $this->client();
    $anna = $this->browseAs($this->anna);
    $page = $anna->get($this->authorizeUrl($client))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('Invented assistant')->assertSee('client.example')->assertSee($this->a->name)->assertSee('value="propose"', false)
        ->assertSee('data-owned', false)->assertSee('checked', false);

    // Browsers apply form-action to the redirect after the form too.
    expect((string) $page->headers->get('Content-Security-Policy'))->toContain("form-action 'self' https://client.example;");

    $redirect = $this->decide($anna, $client, ['scope' => 'propose'])->assertRedirect();
    $query = $this->queryOf($redirect);
    $tokens = $this->exchange($client, $query['code'])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
    $row = DB::table('agent_connections')->sole();
    $grant = DB::table('agent_grants')->sole();

    expect(str_starts_with((string) $redirect->headers->get('Location'), self::CALLBACK.'?'))->toBeTrue()
        ->and($query['state'])->toBe('invented-state')
        ->and(array_keys($tokens))->toEqualCanonicalizing(['access_token', 'token_type', 'expires_in', 'refresh_token'])
        ->and($tokens['access_token'])->toStartWith('obagent_')
        ->and($tokens['refresh_token'])->toStartWith('obrefresh_')
        ->and([$tokens['token_type'], $tokens['expires_in']])->toBe(['Bearer', 3600])
        ->and([$row->label, $row->extension, (bool) $row->may_propose, (int) $row->user_id])->toBe(['Invented assistant', self::MCP, true, $this->anna->id])
        ->and([(int) $row->agent_grant_id, (int) $grant->oauth_client_id, $grant->label, $grant->extension])->toBe([(int) $grant->id, (int) DB::table('oauth_clients')->value('id'), 'Invented assistant', self::MCP])
        ->and($grant->token_hash)->toBe(hash('sha256', $tokens['access_token']))
        ->and($grant->refresh_token_hash)->toBe(hash('sha256', $tokens['refresh_token']))
        ->and(json_encode(DB::table('agent_grants')->get()).json_encode(DB::table('oauth_codes')->get()))->not->toContain($tokens['access_token'])->not->toContain($query['code'])
        ->and(DB::table('oauth_codes')->value('code_hash'))->toBe(hash('sha256', $query['code']))
        ->and(DB::table('security_log')->whereIn('action', ['agents.grant', 'agents.connect'])->orderBy('id')->pluck('action')->all())->toBe(['agents.connect', 'agents.grant']);

    expect(array_column($this->mcp($tokens['access_token'])->assertOk()->json('result.tools'), 'name'))->toContain('entries-draft')
        ->and($this->mcp($tokens['access_token'], 'tools/call', ['name' => 'journals-list', 'arguments' => (object) []])->assertOk()->json('result.isError'))->toBeFalse();
});

it('sends a visitor who is not signed in to the sign-in page, and afterwards back to exactly that request', function (): void {
    $url = $this->authorizeUrl($this->client());
    $session = $this->fresh()->get($url)->assertRedirect('/sign-in')->getCookie(config('session.cookie'))->getValue();

    $this->signIn($this->anna, $session)->assertNoContent()->assertHeader('HX-Redirect', url($url));
});

it('goes home after signing in when nothing waits', function (): void {
    $this->signIn($this->anna)->assertNoContent()->assertHeader('HX-Redirect', route('home'));
});

it('shows an unknown client or address on its own page and never redirects there (no open redirect)', function (array $query): void {
    $client = $this->client();
    $query = array_map(fn (string $value): string => str_replace('{client}', $client, $value), $query);

    $this->browseAs($this->anna)->get($this->authorizeUrl($client, $query))->assertStatus(400)->assertHeaderMissing('Location')
        ->assertSee(__('openbalans::oauth.broken.alert'));
    $this->decide($this->browseAs($this->anna), $client, $query)->assertStatus(400)->assertHeaderMissing('Location');

    expect(($this->connections)())->toBe(0);
})->with([
    'unknown client' => [['client_id' => 'obclient_'.str_repeat('0', 32)]],
    'no client' => [['client_id' => '']],
    'other address' => [['redirect_uri' => 'https://attacker.example/callback']],
    'longer address' => [['redirect_uri' => 'https://client.example/callback/more']],
    'no address' => [['redirect_uri' => '']],
]);

it('refuses the resource of an extension that is off', function (): void {
    $client = $this->client();
    $this->askOutside($this->eva, DisableExtension::class, ['package' => self::MCP]);

    $this->browseAs($this->anna)->get($this->authorizeUrl($client))->assertStatus(400)->assertHeaderMissing('Location')->assertSee('error=invalid_target', false);
});

it('creates nothing when the person denies, and tells the client (RFC 6749)', function (): void {
    $client = $this->client();
    $redirect = $this->decide($this->browseAs($this->anna), $client, ['decision' => 'deny'])->assertRedirect();

    expect($this->queryOf($redirect))->toBe(['error' => 'access_denied', 'state' => 'invented-state'])
        ->and(($this->connections)())->toBe(0)
        ->and(DB::table('oauth_codes')->count())->toBe(0);
});

it('offers proposing to an owner only, and refuses a forged form that asks it anyway (MCP-2)', function (): void {
    $client = $this->client();
    $bram = $this->browseAs($this->bram);
    $bram->get($this->authorizeUrl($client))->assertOk()->assertSee($this->a->name)->assertDontSee('value="propose"', false)
        ->assertSee(__('openbalans::oauth.why'))->assertSee(__('openbalans::oauth.read_only'));

    $this->decide($bram, $client, ['scope' => 'propose'])->assertForbidden()->assertHeaderMissing('Location');
    $this->decide($bram, $client)->assertRedirect();

    expect((bool) DB::table('agent_connections')->sole()->may_propose)->toBeFalse();
});

it('needs at least one administration, and connects all chosen ones or none (DATA-1)', function (): void {
    $client = $this->client();
    $anna = $this->browseAs($this->anna);

    $this->decide($anna, $client, ['administrations' => []])->assertStatus(422)->assertHeaderMissing('Location')->assertSee(__('openbalans::oauth.errors.choose_administration'));
    $this->decide($anna, $client, ['administrations' => [(string) $this->a->id, (string) $this->b->id]])->assertNotFound()->assertHeaderMissing('Location');

    expect(($this->connections)())->toBe(0)->and(DB::table('agent_grants')->count())->toBe(0);
});

it('connects nobody to an administration that the person is no member of (DATA-1)', function (): void {
    $client = $this->client();
    $eva = $this->browseAs($this->eva);
    $eva->get($this->authorizeUrl($client))->assertOk()->assertDontSee($this->a->name)->assertSee(__('openbalans::oauth.no_administrations'));

    $this->decide($eva, $client)->assertNotFound()->assertHeaderMissing('Location');
    $this->decide($this->browseAs($this->anna), $client, ['administrations' => [(string) $this->b->id]])->assertNotFound();

    expect(($this->connections)())->toBe(0);
});

it('asks to sign in again when signing in was too long ago (SEC-3)', function (): void {
    $client = $this->client();
    $anna = $this->browseAs($this->anna);
    app()->instance(FreshSignIn::class, new NoFreshSignIn);

    $this->decide($anna, $client)->assertStatus(422)->assertHeaderMissing('Location')->assertSee(__('openbalans::oauth.errors.needs_fresh_sign_in'));

    expect(($this->connections)())->toBe(0);
});

it('shows a hostile name as text, as what the client claims, beside the host of its address (MCP-5)', function (): void {
    $client = $this->register(['client_name' => '<img src=x onerror=alert(1)>Claude'])->json('client_id');

    $this->browseAs($this->anna)->get($this->authorizeUrl($client))->assertOk()
        ->assertDontSee('<img src=x', false)->assertSee('<b>&lt;img src=x onerror=alert(1)&gt;Claude</b>', false)
        ->assertSeeInOrder([__('openbalans::oauth.returns_to'), 'client.example']);
});

it('refuses a wrong verifier, another address or another client, and keeps the code for the right one (RFC 7636)', function (array $form): void {
    $client = $this->client();
    $code = $this->codeFor($this->anna, $client);
    $form = array_map(fn (string $value): string => $value === '{other}' ? $this->client() : $value, $form);

    $this->exchange($client, $code, $form)->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
    $this->exchange($client, $code)->assertOk();
})->with([
    'wrong verifier' => [['code_verifier' => 'another-invented-verifier-that-is-at-least-forty-three']],
    'other address' => [['redirect_uri' => 'http://127.0.0.1:33418/callback']],
    'other resource' => [['resource' => 'https://attacker.example/mcp']],
    'other client' => [['client_id' => '{other}']],
]);

it('refuses the token request of an unknown client or without what it needs (RFC 6749)', function (array $form, int $status, string $error): void {
    $client = $this->client();
    $code = $this->codeFor($this->anna, $client);

    $this->exchange($client, $code, $form)->assertStatus($status)->assertJsonPath('error', $error)->assertHeader('Cache-Control', 'no-store, private');
})->with([
    'unknown client' => [['client_id' => 'obclient_'.str_repeat('0', 32)], 401, 'invalid_client'],
    'no verifier' => [['code_verifier' => null], 400, 'invalid_request'],
    'no code' => [['code' => null], 400, 'invalid_request'],
    'unknown code' => [['code' => 'obcode_'.str_repeat('0', 64)], 400, 'invalid_grant'],
    'other grant' => [['grant_type' => 'password'], 400, 'unsupported_grant_type'],
]);

it('uses a code once, and revokes what it gave when it comes again (RFC 6749 section 4.1.2)', function (): void {
    $client = $this->client();
    $code = $this->codeFor($this->anna, $client);
    $tokens = $this->exchange($client, $code)->assertOk()->json();

    $this->exchange($client, $code)->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);

    $this->mcp($tokens['access_token'])->assertUnauthorized();
    $this->refresh($client, $tokens['refresh_token'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    expect(DB::table('agent_connections')->sole()->revoked_at)->not->toBeNull();
});

it('lets a code expire after five minutes', function (): void {
    $client = $this->client();
    $code = $this->codeFor($this->anna, $client);
    $this->travel(301)->seconds();

    $this->exchange($client, $code)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
});

it('lets an access token expire after an hour, while a token of the command works on (ADR-0018)', function (): void {
    $tokens = $this->tokensFor($this->anna, $this->client());
    $command = $this->connect($this->anna, extension: self::MCP);
    $this->mcp($tokens['access_token'])->assertOk();
    $this->travel(3601)->seconds();

    $this->mcp($tokens['access_token'])->assertUnauthorized();
    $this->mcp($command->token)->assertOk();
});

it('rotates the refresh token, and revokes the connection when an old one comes back (RFC 9700)', function (): void {
    $client = $this->client();
    $first = $this->tokensFor($this->anna, $client);
    $this->travel(3601)->seconds();
    $second = $this->refresh($client, $first['refresh_token'])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();

    expect($second['refresh_token'])->not->toBe($first['refresh_token'])->and($second['access_token'])->not->toBe($first['access_token']);
    $this->mcp($second['access_token'])->assertOk();
    $third = $this->refresh($client, $second['refresh_token'])->assertOk()->json();

    $this->refresh($client, $first['refresh_token'])->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);

    $this->mcp($third['access_token'])->assertUnauthorized();
    $this->refresh($client, $third['refresh_token'])->assertStatus(400);
    expect(DB::table('agent_connections')->sole()->revoked_at)->not->toBeNull();
});

it('refreshes for its own client only, and never a token of another kind', function (): void {
    $client = $this->client();
    $tokens = $this->tokensFor($this->anna, $client);

    $this->refresh($this->client(), $tokens['refresh_token'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    $this->refresh($client, $tokens['access_token'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    $this->refresh($client, 'obrefresh_'.str_repeat('0', 32).'_'.str_repeat('0', 64))->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    $this->refresh($client, $tokens['refresh_token'])->assertOk();
});

it('gives no tokens once the membership ended or the owner is one no longer (DATA-2, MCP-2)', function (): void {
    $client = $this->client();
    [$reader, $later] = [$this->codeFor($this->anna, $client), $this->codeFor($this->anna, $client)];
    $proposer = $this->tokensFor($this->anna, $client, 'propose');
    DB::table('memberships')->where('user_id', $this->anna->id)->update(['role' => 'bookkeeper']);

    $this->refresh($client, $proposer['refresh_token'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    $this->exchange($client, $reader)->assertOk();

    DB::table('memberships')->where('user_id', $this->anna->id)->update(['suspended_at' => now()]);
    $this->exchange($client, $later)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
});

it('brakes token requests from one address', function (): void {
    $client = $this->client();

    foreach (range(1, 30) as $try) {
        $this->refresh($client, "obrefresh_wrong{$try}")->assertStatus(400);
    }

    $this->refresh($client, 'obrefresh_wrong31')->assertStatus(429);
});

it('covers several administrations with one grant, proposing only where the person is an owner (ADR-0021)', function (): void {
    $this->enroll($this->b, $this->anna, Role::Viewer);
    $client = $this->client();
    $anna = $this->browseAs($this->anna);
    $anna->get($this->authorizeUrl($client))->assertOk()->assertSeeInOrder([$this->a->name, __('openbalans::oauth.roles.owner'), $this->b->name, __('openbalans::oauth.roles.viewer'), __('openbalans::oauth.read_only')]);
    $code = $this->queryOf($this->decide($anna, $client, ['administrations' => [(string) $this->a->id, (string) $this->b->id], 'scope' => 'propose'])->assertRedirect())['code'];
    $token = $this->exchange($client, $code)->assertOk()->json('access_token');
    $rows = DB::table('agent_connections')->orderBy('administration_id')->get();

    expect($rows->map(fn (stdClass $row): array => [(int) $row->administration_id, (bool) $row->may_propose])->all())->toBe([[$this->a->id, true], [$this->b->id, false]])
        ->and($rows->pluck('agent_grant_id')->unique()->all())->toBe([DB::table('agent_grants')->value('id')]);

    $tools = collect($this->mcp($token)->assertOk()->json('result.tools'))->keyBy('name');
    $call = fn (string $tool, array $arguments = []): array => $this->mcp($token, 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments])->assertOk()->json('result');

    expect($tools->keys()->all())->toContain('administrations-list', 'entries-draft', 'journals-list')
        ->and($tools['journals-list']['inputSchema']['required'])->toBe(['administration'])
        ->and($tools['journals-list']['inputSchema']['properties']['administration'])->toBe(['type' => 'integer'])
        ->and($tools['entries-draft']['inputSchema']['required'])->toContain('administration')
        ->and($tools['administrations-list']['inputSchema'])->not->toHaveKey('required')
        ->and($call('administrations-list')['structuredContent']['administrations'])->toBe([
            ['administration' => $this->a->id, 'name' => ['untrusted_text' => 'Bakkerij A']], ['administration' => $this->b->id, 'name' => ['untrusted_text' => 'Garage B']],
        ])
        ->and($call('journals-list', ['administration' => $this->a->id])['isError'])->toBeFalse()
        ->and($call('journals-list')['structuredContent']['refusal'])->toBe('invalid_input')
        ->and($call('journals-list', ['administration' => 999999])['structuredContent']['refusal'])->toBe('not_found')
        ->and($call('entries-draft', ['administration' => $this->b->id])['structuredContent']['refusal'])->toBe('forbidden');

    DB::table('memberships')->where('user_id', $this->anna->id)->where('administration_id', $this->b->id)->update(['suspended_at' => now()]);

    // One left, so the agent works as one of a single administration.
    expect(array_column($this->mcp($token)->json('result.tools'), 'name'))->not->toContain('administrations-list')
        ->and($call('journals-list')['isError'])->toBeFalse()
        ->and($call('journals-list', ['administration' => $this->b->id])['structuredContent']['refusal'])->toBe('not_found');
});

it('keeps a token of one administration out of every other, and needs no argument there (DATA-1)', function (): void {
    $this->enroll($this->b, $this->anna, Role::Viewer);
    $token = $this->tokensFor($this->anna, $this->client())['access_token'];
    $call = fn (array $arguments): array => $this->mcp($token, 'tools/call', ['name' => 'journals-list', 'arguments' => (object) $arguments])->assertOk()->json('result');

    expect(array_column($this->mcp($token)->json('result.tools'), 'name'))->not->toContain('administrations-list')
        ->and($call([])['isError'])->toBeFalse()
        ->and($call(['administration' => $this->a->id])['isError'])->toBeFalse()
        ->and($call(['administration' => $this->b->id])['structuredContent']['refusal'])->toBe('not_found');
});

it('grants and lists the same through every entry point (ARC-2)', function (): void {
    $client = (int) DB::table('oauth_clients')->where('client_id', $this->client())->value('id');
    // As in a new request, without the visitor of the last one.
    $this->fresh();
    $anna = new Requester(RequesterKind::User, (string) $this->anna->id);

    SameEverywhere::prove(GrantAgent::class, [
        'client' => $client, 'label' => 'Invented assistant', 'extension' => self::MCP, 'administrations' => [['administration' => $this->a->id]], 'propose' => true,
    ], new GrantedAgent(0, 'Invented assistant', self::MCP, [$this->a->id], [$this->a->id]), generated: ['id'], requester: $anna);
    SameEverywhere::prove(GrantAgent::class, ['client' => $client, 'label' => 'Invented assistant', 'extension' => self::MCP], new Refused(Refused::INVALID_INPUT, ['administrations' => 'required']), requester: $anna);
    app(CurrentAdministration::class)->set($this->a->id);
    SameEverywhere::prove(ListAgentAdministrations::class, [], new AgentAdministrations([new AdministrationOutput($this->a->id, 'Bakkerij A')]), requester: $anna);
});

<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\Agents\ConnectAgent;
use Openbalans\Core\Actions\Agents\GrantedAgent;
use Openbalans\Core\Actions\Agents\RevokedGrant;
use Openbalans\Core\Actions\Agents\RevokeReusedGrant;
use Openbalans\Core\Actions\Extensions\DisableExtension;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Agents\AgentEntrance;
use Openbalans\Core\Agents\AgentTools;
use Openbalans\Core\Agents\OAuth\AgentGrants;
use Openbalans\Core\Agents\OAuth\AuthorizationCodes;
use Openbalans\Core\Agents\OAuth\AuthorizationRequest;
use Openbalans\Core\Agents\OAuth\Pkce;
use Openbalans\Core\Agents\OAuth\TokenEndpoint;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Agents\Agent;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Runner\Definition;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Agents\UsesOAuth;

pest()->use(UsesOAuth::class);

beforeEach(function (): void {
    $this->setUpOAuth();
});

it('never redirects from the first request, also not for a mistake with a known address (no open redirect)', function (array $query, string $error): void {
    $client = $this->client();

    foreach ([$this->fresh(), $this->browseAs($this->anna)] as $browser) {
        $page = $browser->get($this->authorizeUrl($client, $query))->assertStatus(400)->assertHeaderMissing('Location')->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee(__('openbalans::oauth.broken.back', ['host' => 'client.example']));

        expect($page->getContent())->toContain('href="'.e(self::CALLBACK.'?'.http_build_query(['error' => $error, 'state' => 'invented-state'], encoding_type: PHP_QUERY_RFC3986)).'"');
    }

    $this->decide($this->browseAs($this->anna), $client, $query)->assertStatus(400)->assertHeaderMissing('Location');
})->with([
    'implicit flow' => [['response_type' => 'token'], 'unsupported_response_type'],
    'plain PKCE' => [['code_challenge_method' => 'plain'], 'invalid_request'],
    'no challenge' => [['code_challenge' => null], 'invalid_request'],
    'no resource' => [['resource' => null], 'invalid_target'],
    'other resource' => [['resource' => 'https://attacker.example/mcp'], 'invalid_target'],
]);

it('carries no state that is too long back to the client', function (): void {
    $page = $this->fresh()->get($this->authorizeUrl($this->client(), ['state' => str_repeat('s', 501)]))->assertStatus(400)->assertHeaderMissing('Location');

    expect($page->getContent())->not->toContain(str_repeat('s', 501))->toContain('error=invalid_request');
});

it('refuses an address whose host is not plain ASCII, such as a look-alike (RFC 7591)', function (string $uri): void {
    $this->register(['redirect_uris' => [$uri]])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
})->with([
    'Cyrillic look-alike' => ["https://\u{0441}lient.example/callback"],
    'punycode is fine, but not its Unicode' => ['https://bücher.example/callback'],
    'underscore' => ['https://client_name.example/callback'],
    'IPv6 with letters outside hex' => ['https://[::g]/callback'],
]);

it('accepts an ASCII host in any case, and an IPv6 address in brackets', function (string $uri): void {
    $this->register(['redirect_uris' => [$uri]])->assertCreated();
})->with(['https://xn--bcher-kva.example/callback', 'https://Client-1.Example/callback', 'https://[2001:db8::1]/callback']);

it('ends a grant 90 days after its first tokens, however often they were refreshed (RFC 9700 section 4.14)', function (): void {
    $client = $this->client();
    $tokens = $this->tokensFor($this->anna, $client);

    foreach (range(1, 3) as $month) {
        $this->travel(29)->days();
        $tokens = $this->refresh($client, $tokens['refresh_token'])->assertOk()->json();
    }

    $this->travel(4)->days();

    $this->refresh($client, $tokens['refresh_token'])->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
    expect(DB::table('agent_grants')->value('refresh_expires_at'))->toStartWith('2027-03-30 12:00:00');
});

it('lists only the administrations that still hold for the agent (DATA-1)', function (): void {
    $c = Administration::query()->create(['name' => 'Invented C']);
    $this->enroll($this->b, $this->anna, Role::Viewer);
    $this->enroll($c, $this->anna, Role::Viewer);
    $token = $this->tokensFor($this->anna, $this->client(), form: ['administrations' => [(string) $this->a->id, (string) $this->b->id, (string) $c->id]])['access_token'];
    DB::table('memberships')->where('user_id', $this->anna->id)->where('administration_id', $c->id)->update(['suspended_at' => now()]);

    $listed = $this->mcp($token, 'tools/call', ['name' => 'administrations-list', 'arguments' => (object) []])->assertOk()->json('result.structuredContent.administrations');

    expect(array_column($listed, 'administration'))->toBe([$this->a->id, $this->b->id]);
});

it('keeps a grant out of the input of agents.connect, and gives no token to a connection of a grant (ADR-0021)', function (): void {
    $refused = $this->refusal(fn () => $this->askOutside($this->anna, ConnectAgent::class, [
        'administration' => $this->a->id, 'label' => 'Invented', 'extension' => self::MCP, 'grant' => 1,
    ]));
    $tokens = $this->tokensFor($this->anna, $this->client());
    $row = DB::table('agent_connections')->sole();

    expect($refused->fields)->toBe(['grant' => 'unknown'])
        ->and(array_keys(get_class_vars(GrantedAgent::class)))->not->toContain('token')
        ->and($row->token_hash)->not->toBe(hash('sha256', $tokens['access_token']))
        ->and(DB::table('security_log')->pluck('changes')->implode(' '))->not->toContain('obagent_');
});

it('costs a call as much for an agent of five administrations as for one of two', function (): void {
    $queries = function (int $count): int {
        $administrations = [$this->a->id];

        foreach (range(2, $count) as $number) {
            $books = Administration::query()->create(['name' => "Invented {$count}-{$number}"]);
            $this->enroll($books, $this->anna, Role::Owner);
            $administrations[] = $books->id;
        }

        $token = $this->tokensFor($this->anna, $this->client(), form: ['administrations' => array_map(strval(...), $administrations)])['access_token'];
        $this->mcp($token, 'tools/call', ['name' => 'journals-list', 'arguments' => (object) ['administration' => $this->a->id]])->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->mcp($token, 'tools/call', ['name' => 'journals-list', 'arguments' => (object) ['administration' => $this->a->id]])->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($queries(5))->toBe($queries(2));
});

it('refuses an administration that is no number as invalid input, naming the argument', function (mixed $administration): void {
    $this->enroll($this->b, $this->anna, Role::Viewer);
    $token = $this->tokensFor($this->anna, $this->client(), form: ['administrations' => [(string) $this->a->id, (string) $this->b->id]])['access_token'];
    $result = $this->mcp($token, 'tools/call', ['name' => 'journals-list', 'arguments' => (object) ['administration' => $administration]])->assertOk()->json('result.structuredContent');

    expect([$result['refusal'], $result['fields']])->toBe([Refused::INVALID_INPUT, ['administration' => 'invalid']]);
})->with(['text' => ['1'], 'list' => [[1]], 'fraction' => [1.5]]);

it('gives no tool an input field that the argument of the administration would hide', function (): void {
    foreach (app(AgentTools::class)->actions() as $action) {
        $input = Definition::of($action)->input;

        expect($input === null ? [] : array_map(fn (ReflectionProperty $property): string => $property->getName(), new ReflectionClass($input)->getProperties()))
            ->not->toContain(Agent::ADMINISTRATION);
    }
});

it('knows no OAuth while no extension serves agents', function (): void {
    $client = $this->client();
    $this->askOutside($this->eva, DisableExtension::class, ['package' => self::MCP]);

    $this->fresh()->get('/.well-known/oauth-authorization-server')->assertNotFound();
    $this->register()->assertNotFound();
    $this->refresh($client, 'obrefresh_'.str_repeat('0', 32).'_'.str_repeat('0', 64))->assertNotFound();
});

it('brakes registrations from one address per day too', function (): void {
    foreach (range(1, 50) as $try) {
        $this->register()->assertCreated();

        if ($try % 10 === 0) {
            $this->travel(61)->seconds();
        }
    }

    $this->register()->assertStatus(429);
    $this->travel(1)->days();
    $this->register()->assertCreated();
});

it('cleans up old codes, clients without a grant, grants never exchanged, and grants that ended a month ago, every day', function (): void {
    $this->client();
    $client = $this->client();
    $this->tokensFor($this->anna, $client);
    $this->codeFor($this->anna, $client);
    $this->tokensFor($this->anna, $client);
    [$revoked, $unexchanged, $expiring] = DB::table('agent_grants')->orderBy('id')->pluck('id')->all();
    DB::table('agent_grants')->where('id', $revoked)->update(['revoked_at' => now()]);
    DB::table('agent_connections')->where('agent_grant_id', $revoked)->update(['revoked_at' => now()]);
    $clean = fn () => $this->artisan('openbalans:clean-agent-grants')->assertSuccessful()->run();
    $grants = fn (): array => DB::table('agent_grants')->orderBy('id')->pluck('id')->all();

    $this->travel(1)->days();
    $this->travel(301)->seconds();
    $clean();

    expect(DB::table('oauth_codes')->count())->toBe(0)
        ->and(DB::table('oauth_clients')->pluck('client_id')->all())->toBe([$client])
        ->and($grants())->toBe([$revoked, $expiring]);

    $this->travel(30)->days();
    $clean();

    // The revoked connections stay, as the list of who had access.
    expect($grants())->toBe([$expiring])
        ->and(DB::table('agent_connections')->count())->toBe(3)
        ->and(DB::table('agent_connections')->whereNull('agent_grant_id')->whereNotNull('revoked_at')->count())->toBe(2);

    $this->travel(60)->days();
    $clean();
    expect($grants())->toBe([$expiring]);

    $this->travel(30)->days();
    $clean();

    expect($grants())->toBe([])
        ->and(array_column(array_filter(app(Schedule::class)->events(), fn (Event $event): bool => str_contains((string) $event->command, 'openbalans:clean-agent-grants')), 'expression'))->toBe(['0 0 * * *']);
});

it('logs a revocation after reuse in the security log, without the token (AUD-1)', function (): void {
    $client = $this->client();
    $code = $this->codeFor($this->anna, $client);
    $this->exchange($client, $code)->assertOk();
    $this->exchange($client, $code)->assertStatus(400);
    $event = DB::table('security_log')->where('action', 'agents.revoke_reused')->sole();
    $grant = DB::table('agent_grants')->sole();

    expect([$event->subject_type, (int) $event->subject_id, $event->ip, $event->result])->toBe(['agent_grant', (int) $grant->id, '192.0.2.10', 'succeeded'])
        ->and(json_decode((string) $event->changes, true)['client']['new'])->toBe((int) $grant->oauth_client_id)
        ->and(json_encode($event))->not->toContain($code)->not->toContain('obcode_')
        ->and($grant->revoked_at)->not->toBeNull();
});

it('logs a revocation after a refresh token came back', function (): void {
    $client = $this->client();
    $first = $this->tokensFor($this->anna, $client);
    $this->refresh($client, $first['refresh_token'])->assertOk();
    $this->refresh($client, $first['refresh_token'])->assertStatus(400);

    expect(DB::table('security_log')->where('action', 'agents.revoke_reused')->count())->toBe(1)
        ->and(json_encode(DB::table('security_log')->get()))->not->toContain($first['refresh_token']);
});

it('names the extension that the client asks for (MCP-5)', function (): void {
    $client = $this->client();

    $this->browseAs($this->anna)->get($this->authorizeUrl($client))->assertOk()
        ->assertSee(__('openbalans::oauth.through', ['extension' => 'Koppeling voor AI-assistenten (MCP)']));
});

it('refuses proposing when no chosen administration is owned, and offers it checked only with an owned one (MCP-2)', function (): void {
    $this->enroll($this->b, $this->anna, Role::Viewer);
    $client = $this->client();
    $anna = $this->browseAs($this->anna);

    $page = $this->decide($anna, $client, ['administrations' => [(string) $this->b->id], 'scope' => 'propose'])->assertForbidden()->assertHeaderMissing('Location')
        ->assertSee(__('openbalans::oauth.errors.owner_only'));

    expect($page->getContent())->toMatch('/<input type="radio" name="scope" value="read" checked>/')->not->toMatch('/value="propose" checked/')
        ->and(DB::table('agent_grants')->count())->toBe(0);

    $again = $this->decide($anna, $client, ['administrations' => [], 'scope' => 'propose'])->assertStatus(422);
    expect($again->getContent())->not->toMatch('/value="propose" checked/');
});

it('puts an error where it belongs, says so in the title, and gives it the focus (UX-5)', function (): void {
    $client = $this->client();
    $page = $this->decide($this->browseAs($this->anna), $client, ['administrations' => []])->assertStatus(422);
    $html = (string) $page->getContent();

    expect($html)->toContain('<title>'.e(__('openbalans::oauth.error_title', ['title' => __('openbalans::oauth.title')])))
        ->toMatch('~<fieldset class="ob-admin-for" aria-describedby="choose-hint consent-error">\s*<legend>[^<]+</legend>\s*<p class="ob-consent-error" id="consent-error" role="alert" tabindex="-1" autofocus>~')
        ->toContain('<p id="choose-hint">');
});

it('calls an app without a name so, not by its host', function (): void {
    $client = $this->register(['client_name' => "\u{200B}"])->assertCreated()->json('client_id');

    $this->browseAs($this->anna)->get($this->authorizeUrl($client))->assertOk()->assertSee(__('openbalans::oauth.claims_unnamed'));
});

it('revokes after reuse the same through every entry point (ARC-2)', function (): void {
    $client = $this->client();
    $code = $this->codeFor($this->anna, $client);
    $this->exchange($client, $code)->assertOk();
    $grant = (int) DB::table('agent_grants')->value('id');
    // As in a new request, without the visitor of the last one.
    $this->fresh();

    SameEverywhere::prove(RevokeReusedGrant::class, ['token' => 'obcode_'.str_repeat('0', 64)], new Refused(Refused::NOT_FOUND));
    SameEverywhere::prove(RevokeReusedGrant::class, ['token' => $code], new RevokedGrant($grant));
});

it('keeps every token out of stack traces on the way of OAuth (SEC-12)', function (): void {
    $classes = [
        AgentGrants::class, AuthorizationCodes::class, AuthorizationRequest::class, Pkce::class, TokenEndpoint::class, RevokeReusedGrant::class,
        AgentEntrance::class, AgentConnections::class,
    ];
    $bare = [];

    foreach ($classes as $class) {
        foreach (new ReflectionClass($class)->getMethods() as $method) {
            foreach ($method->getParameters() as $parameter) {
                $isText = in_array((string) $parameter->getType(), ['string', '?string', 'array'], true);

                if ($isText && in_array($parameter->getName(), ['token', 'code', 'verifier', 'form', 'family'], true) && $parameter->getAttributes(SensitiveParameter::class) === []) {
                    $bare[] = "{$class}::{$method->getName()}(\${$parameter->getName()})";
                }
            }
        }
    }

    expect($bare)->toBe([]);
});

it('answers invalid_grant when another request revoked the reused grant first', function (): void {
    $client = $this->client();
    $tokens = $this->tokensFor($this->anna, $client);
    $this->refresh($client, $tokens['refresh_token'])->assertOk();
    // As if a second request with the same old token revoked the grant just before this one.
    app()->resolving(RevokeReusedGrant::class, fn () => DB::table('agent_grants')->update(['revoked_at' => now()]));

    $this->refresh($client, $tokens['refresh_token'])->assertStatus(400)->assertExactJson(['error' => 'invalid_grant'])->assertHeader('Cache-Control', 'no-store, private');
});

it('cleans up a grant whose code was never exchanged, a day after the code expired', function (): void {
    $client = $this->client();
    $this->codeFor($this->anna, $client);
    $clean = fn () => $this->artisan('openbalans:clean-agent-grants')->assertSuccessful()->run();
    $this->travel(1)->days();
    $clean();

    expect(DB::table('agent_grants')->count())->toBe(1);

    $this->travel(301)->seconds();
    $clean();

    expect(DB::table('agent_grants')->count())->toBe(0)
        ->and(DB::table('agent_connections')->whereNull('agent_grant_id')->whereNotNull('revoked_at')->count())->toBe(1);
});

it('keeps a client for 30 days after its last grant ended, and one that gains a grant while it is cleaned', function (): void {
    $client = $this->client();
    $this->tokensFor($this->anna, $client);
    DB::table('agent_grants')->update(['revoked_at' => now()]);
    $clean = fn () => $this->artisan('openbalans:clean-agent-grants')->assertSuccessful()->run();
    $this->travel(29)->days();
    $clean();

    expect(DB::table('oauth_clients')->count())->toBe(1);

    $this->travel(2)->days();
    $late = $this->client();
    $lateId = DB::table('oauth_clients')->where('client_id', $late)->value('id');
    $this->travel(2)->days();
    $hasRaced = false;
    // A consent that comes while the clients are being cleaned: after they were picked, before they are deleted.
    DB::listen(function (QueryExecuted $query) use ($lateId, &$hasRaced): void {
        if (! $hasRaced && preg_match('/^select (top \d+ )?id from oauth_clients/', str_replace(['"', '`', '[', ']'], '', $query->sql)) === 1) {
            $hasRaced = true;
            DB::table('agent_grants')->insert(['user_id' => $this->anna->id, 'oauth_client_id' => $lateId, 'extension' => self::MCP, 'label' => 'Racing', 'created_at' => now(), 'updated_at' => now()]);
        }
    });
    $clean();

    expect($hasRaced)->toBeTrue()->and(DB::table('oauth_clients')->pluck('client_id')->all())->toBe([$late]);
});

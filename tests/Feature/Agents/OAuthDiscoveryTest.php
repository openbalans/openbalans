<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\Extensions\DisableExtension;
use Tests\Support\Agents\UsesOAuth;

pest()->use(UsesOAuth::class);

beforeEach(function (): void {
    $this->setUpOAuth();
});

it('describes the authorization server at the root, with PKCE and public clients only (RFC 8414)', function (): void {
    $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertExactJson([
        'issuer' => 'http://localhost',
        'authorization_endpoint' => 'http://localhost/oauth/authorize',
        'token_endpoint' => 'http://localhost/oauth/token',
        'registration_endpoint' => 'http://localhost/oauth/register',
        'response_types_supported' => ['code'],
        'grant_types_supported' => ['authorization_code', 'refresh_token'],
        'code_challenge_methods_supported' => ['S256'],
        'token_endpoint_auth_methods_supported' => ['none'],
    ]);
});

it('describes the MCP extension as a protected resource while it is on (RFC 9728)', function (): void {
    $this->getJson('/.well-known/oauth-protected-resource/extensions/openbalans--mcp')->assertOk()->assertExactJson([
        'resource' => self::RESOURCE,
        'authorization_servers' => ['http://localhost'],
        'bearer_methods_supported' => ['header'],
    ]);

    $this->askOutside($this->eva, DisableExtension::class, ['package' => self::MCP]);

    $this->getJson('/.well-known/oauth-protected-resource/extensions/openbalans--mcp')->assertNotFound();
});

it('describes no extension that is unknown or serves no agents', function (string $path): void {
    $this->getJson("/.well-known/oauth-protected-resource{$path}")->assertNotFound();
})->with(['/extensions/acme--unknown', '/extensions/openbalans--mcp/more', '', '/extensions/openbalans/mcp']);

it('points an MCP client without a valid token to that description (RFC 9728, MCP authorization)', function (): void {
    $this->mcp('obagent_'.str_repeat('0', 64))->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="http://localhost/.well-known/oauth-protected-resource/extensions/openbalans--mcp"');
});

it('registers a public client without signing in, and gives its id (RFC 7591)', function (): void {
    $response = $this->register(['redirect_uris' => [self::CALLBACK, 'http://127.0.0.1:33418/callback']])->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
    $row = DB::table('oauth_clients')->sole();

    expect($response->json('client_id'))->toStartWith('obclient_')->toBe($row->client_id)
        ->and($response->json())->toMatchArray([
            'client_name' => 'Invented assistant', 'redirect_uris' => [self::CALLBACK, 'http://127.0.0.1:33418/callback'], 'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'],
        ])
        ->and($response->json())->not->toHaveKey('client_secret')
        ->and($row->name)->toBe('Invented assistant');
});

it('accepts an address on the own computer of the client, with any port', function (string $uri): void {
    $this->register(['redirect_uris' => [$uri]])->assertCreated();
})->with(['http://localhost/callback', 'http://localhost:8080/callback', 'http://127.0.0.1:33418/callback', 'http://[::1]:5000/callback', 'https://client.example/callback?app=1']);

it('refuses an address that could leak the code', function (mixed $uris): void {
    $this->register(['redirect_uris' => $uris])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');

    expect(DB::table('oauth_clients')->count())->toBe(0);
})->with([
    'none' => [[]],
    'no list' => ['https://client.example/callback'],
    'not text' => [[42]],
    'plain http elsewhere' => [['http://client.example/callback']],
    'custom scheme' => [['invented-app://callback']],
    'javascript' => [['javascript:alert(1)']],
    'fragment' => [['https://client.example/callback#code']],
    'user in it' => [['https://user@client.example/callback']],
    'no host' => [['https:///callback']],
    'relative' => [['/callback']],
    'line break' => [["https://client.example/call\nback"]],
    'eleven' => [array_map(fn (int $number): string => "https://client.example/callback/{$number}", range(1, 11))],
    'lookalike of the own computer' => [['http://localhost.client.example/callback']],
]);

it('refuses a confidential client or anything but the code flow (RFC 7591)', function (array $metadata): void {
    $this->register($metadata)->assertStatus(400)->assertJsonPath('error', 'invalid_client_metadata');
})->with([
    'secret' => [['token_endpoint_auth_method' => 'client_secret_basic']],
    'implicit' => [['response_types' => ['token']]],
    'client credentials' => [['grant_types' => ['client_credentials']]],
    'name too long' => [['client_name' => str_repeat('a', 101)]],
    'name not text' => [['client_name' => ['Invented']]],
]);

it('removes control and format characters from the name, which is what the client claims (MCP-5)', function (): void {
    $this->register(['client_name' => "Invented\u{202E}gnp.exe\u{0007} \u{200B}assistant\n"])->assertCreated()->assertJsonPath('client_name', 'Inventedgnp.exe assistant');

    expect(DB::table('oauth_clients')->value('name'))->toBe('Inventedgnp.exe assistant');
});

it('brakes registrations from one address', function (): void {
    foreach (range(1, 10) as $try) {
        $this->register()->assertCreated();
    }

    $this->register()->assertStatus(429);
    $this->register(ip: '192.0.2.11')->assertCreated();
});

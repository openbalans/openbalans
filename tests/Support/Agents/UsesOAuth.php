<?php

declare(strict_types=1);

namespace Tests\Support\Agents;

use Illuminate\Routing\Route;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Testing\TestResponse;
use Openbalans\Core\Ledger\Actions\SetUpLedger;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\Visitor;
use Tests\Support\SignIns\MakesSignInMethods;

use function Pest\Laravel\withoutVite;

/** An invented MCP client that connects with OAuth, as Claude does, to the real MCP extension, which is on. */
trait UsesOAuth
{
    use HasAgents;
    use MakesSignInMethods;

    protected const string MCP = 'openbalans/mcp';

    protected const string RESOURCE = 'http://localhost/extensions/openbalans--mcp';

    protected const string CALLBACK = 'https://client.example/callback';

    protected const string VERIFIER = 'invented-verifier-that-is-at-least-forty-three-characters';

    protected function setUpOAuth(): void
    {
        $this->travelTo('2026-12-30 12:00:00 UTC');
        $this->useCheapHashes();
        $this->setUpInstallation();
        withoutVite();
        config(['app.url' => 'http://localhost', 'session.driver' => 'database']);
        $this->ask($this->bram, SetUpLedger::class, ['legalForm' => 'sole_trader', 'startsOn' => '2026-01-01', 'endsOn' => '2026-12-31']);
        $this->turnOn(self::MCP);
    }

    /** @param  array<string, mixed>  $metadata */
    protected function register(array $metadata = [], string $ip = '192.0.2.10'): TestResponse
    {
        return $this->fresh()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/oauth/register', [
            'client_name' => 'Invented assistant', 'redirect_uris' => [self::CALLBACK], 'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], ...$metadata,
        ]);
    }

    protected function client(): string
    {
        return $this->register()->assertCreated()->json('client_id');
    }

    protected function challenge(string $verifier = self::VERIFIER): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** @param  array<string, string|null>  $query  null leaves one out */
    protected function request(string $client, array $query = []): array
    {
        return array_filter([
            'response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::CALLBACK, 'code_challenge' => $this->challenge(),
            'code_challenge_method' => 'S256', 'state' => 'invented-state', 'resource' => self::RESOURCE, ...$query,
        ], fn (?string $value): bool => $value !== null);
    }

    /** @param  array<string, string|null>  $query */
    protected function authorizeUrl(string $client, array $query = []): string
    {
        return '/oauth/authorize?'.http_build_query($this->request($client, $query));
    }

    /** Every request starts like one to a real server, which remembers nothing of the one before, as in HasSignIns. */
    protected function fresh(?string $session = null): static
    {
        $this->defaultCookies = [];
        app('session')->forgetDrivers();
        app()->forgetScopedInstances();
        array_map(app()->forgetInstance(...), ['session.store', Visitor::class, StartSession::class]);
        array_map(fn (Route $route) => $route->flushController(), app('router')->getRoutes()->getRoutes());

        return $session === null ? $this : $this->withCookie(config('session.cookie'), $session);
    }

    protected function signIn(User $who, ?string $session = null): TestResponse
    {
        $this->giveMethod($who);

        return $this->fresh($session)->post('/sign-in/password', ['email' => $who->email, 'password' => self::PASSWORD, 'code' => $this->code()], ['HX-Request' => 'true']);
    }

    /** @var array<int, string> the session of each person, signed in once per test */
    protected array $sessions = [];

    protected function browseAs(User $who): static
    {
        return $this->fresh($this->sessions[$who->id] ??= $this->signIn($who)->assertNoContent()->getCookie(config('session.cookie'))->getValue());
    }

    /** @param  array<string, mixed>  $form */
    protected function decide(self $browser, string $client, array $form = []): TestResponse
    {
        return $browser->post('/oauth/authorize', array_filter([
            ...$this->request($client), 'administrations' => [(string) $this->a->id], 'scope' => 'read', 'decision' => 'allow', ...$form,
        ], fn (mixed $value): bool => $value !== null));
    }

    /** @return array<string, string> */
    protected function queryOf(TestResponse $redirect): array
    {
        parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);

        return array_map(strval(...), $query);
    }

    /** @param  array<string, mixed>  $form */
    protected function codeFor(User $who, string $client, string $scope = 'read', array $form = []): string
    {
        $redirect = $this->decide($this->browseAs($who), $client, ['scope' => $scope, ...$form])->assertRedirect();

        return $this->queryOf($redirect)['code'];
    }

    /** @param  array<string, string|null>  $form */
    protected function exchange(string $client, string $code, array $form = []): TestResponse
    {
        return $this->fresh()->post('/oauth/token', array_filter([
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::CALLBACK, 'client_id' => $client,
            'code_verifier' => self::VERIFIER, 'resource' => self::RESOURCE, ...$form,
        ], fn (?string $value): bool => $value !== null));
    }

    protected function refresh(string $client, string $token): TestResponse
    {
        return $this->fresh()->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $token, 'client_id' => $client]);
    }

    /** @return array<string, mixed> the answer of the token endpoint */
    /** @param  array<string, mixed>  $form */
    protected function tokensFor(User $who, string $client, string $scope = 'read', array $form = []): array
    {
        return $this->exchange($client, $this->codeFor($who, $client, $scope, $form))->assertOk()->json();
    }

    /** @param  array<string, mixed>  $params */
    protected function mcp(string $token, string $method = 'tools/list', array $params = []): TestResponse
    {
        return $this->fresh()->postJson('/extensions/openbalans--mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, ...($params === [] ? [] : ['params' => $params])], [
            'Authorization' => "Bearer {$token}", 'Accept' => 'application/json, text/event-stream',
        ]);
    }
}

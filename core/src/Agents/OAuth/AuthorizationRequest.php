<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

use Openbalans\Core\Models\OAuthClient;
use SensitiveParameter;

/** A request of the authorization code flow, checked (RFC 6749 section 4.1.1, RFC 7636, RFC 8707). */
final readonly class AuthorizationRequest
{
    private const int MAX_STATE = 500;

    public function __construct(
        public OAuthClient $client,
        public string $redirectUri,
        public string $challenge,
        public ?string $state,
        public string $resource,
        public string $package,
    ) {}

    /**
     * An unknown client or address is told on our own page, never at that address, which could be anybody's. Everything
     * else goes back to the client, with its state.
     *
     * @param  array<mixed>  $input  as the browser sent it, untrusted
     *
     * @throws OAuthError
     */
    public static function of(array $input, OAuthClients $clients, AgentResources $resources): self
    {
        $client = $clients->find($input['client_id'] ?? null);
        $redirectUri = self::text($input, 'redirect_uri');

        if (! $client instanceof OAuthClient || $redirectUri === null || ! in_array($redirectUri, $client->redirect_uris, true)) {
            throw new OAuthError('invalid_client');
        }

        $state = self::text($input, 'state');

        if ($state !== null && strlen($state) > self::MAX_STATE) {
            throw new OAuthError('invalid_request', redirectUri: $redirectUri);
        }

        $fail = fn (string $error): OAuthError => new OAuthError($error, redirectUri: $redirectUri, state: $state);
        $challenge = self::text($input, 'code_challenge');
        $resource = self::text($input, 'resource');
        $package = $resource === null ? null : $resources->package($resource);

        return match (true) {
            self::text($input, 'response_type') !== 'code' => throw $fail('unsupported_response_type'),
            self::text($input, 'code_challenge_method') !== 'S256' || $challenge === null || ! Pkce::isChallenge($challenge) => throw $fail('invalid_request'),
            $resource === null || $package === null => throw $fail('invalid_target'),
            default => new self($client, $redirectUri, $challenge, $state, $resource, $package),
        };
    }

    /** @return array<string, string> what the form carries to the next step */
    public function fields(): array
    {
        return array_filter([
            'response_type' => 'code', 'client_id' => $this->client->client_id, 'redirect_uri' => $this->redirectUri, 'code_challenge' => $this->challenge,
            'code_challenge_method' => 'S256', 'state' => $this->state, 'resource' => $this->resource,
        ], fn (?string $value): bool => $value !== null);
    }

    /** @param  array<string, string>  $query */
    public static function back(string $redirectUri, array $query): string
    {
        return $redirectUri.(str_contains($redirectUri, '?') ? '&' : '?').http_build_query($query, encoding_type: PHP_QUERY_RFC3986);
    }

    public function answer(#[SensitiveParameter] string $code): string
    {
        return self::back($this->redirectUri, array_filter(['code' => $code, 'state' => $this->state], fn (?string $value): bool => $value !== null));
    }

    /** What the person sees: the name the client chose, or else the host of its address, which it cannot choose. */
    public function label(): string
    {
        return $this->client->name !== '' ? $this->client->name : mb_substr(RedirectUris::host($this->redirectUri), 0, ClientName::MAX);
    }

    /** @param  array<mixed>  $input */
    private static function text(array $input, string $key): ?string
    {
        return is_string($input[$key] ?? null) && $input[$key] !== '' ? $input[$key] : null;
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

use Openbalans\Core\Models\OAuthClient;

/** Dynamic client registration for public clients only (RFC 7591). The only class that reaches oauth_clients. */
final class OAuthClients
{
    public const int MAX_REDIRECT_URIS = 10;

    /**
     * @param  array<mixed>  $metadata  as the client sent it, untrusted
     *
     * @throws OAuthError invalid_redirect_uri or invalid_client_metadata
     */
    public function register(array $metadata): OAuthClient
    {
        $uris = $metadata['redirect_uris'] ?? null;

        if (! is_array($uris) || ! array_is_list($uris) || $uris === [] || count($uris) > self::MAX_REDIRECT_URIS || ! array_all($uris, RedirectUris::isAllowed(...))) {
            throw new OAuthError('invalid_redirect_uri');
        }

        $name = ClientName::clean($metadata['client_name'] ?? null);
        $isPublic = ($metadata['token_endpoint_auth_method'] ?? 'none') === 'none';
        $grants = $metadata['grant_types'] ?? ['authorization_code'];
        $responses = $metadata['response_types'] ?? ['code'];

        if ($name === null || ! $isPublic || ! $this->isSubset($grants, ['authorization_code', 'refresh_token']) || ! $this->isSubset($responses, ['code'])) {
            throw new OAuthError('invalid_client_metadata');
        }

        /** @var list<string> $uris */
        return OAuthClient::query()->create(['client_id' => 'obclient_'.bin2hex(random_bytes(16)), 'name' => $name, 'redirect_uris' => array_values(array_unique($uris))]);
    }

    public function find(mixed $clientId): ?OAuthClient
    {
        return is_string($clientId) && preg_match('/^obclient_[0-9a-f]{32}$/D', $clientId) === 1
            ? OAuthClient::query()->where('client_id', $clientId)->first()
            : null;
    }

    public function exists(int $id): bool
    {
        return OAuthClient::query()->whereKey($id)->exists();
    }

    /** @param  list<string>  $allowed */
    private function isSubset(mixed $values, array $allowed): bool
    {
        return is_array($values) && $values !== [] && array_all($values, fn (mixed $value): bool => in_array($value, $allowed, true));
    }
}

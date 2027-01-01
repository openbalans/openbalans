<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

use Openbalans\Core\Actions\Agents\RevokeReusedGrant;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Models\AgentGrant;
use Openbalans\Core\Models\OAuthClient;
use Openbalans\Core\Models\OAuthCode;
use Openbalans\Core\Transaction;
use SensitiveParameter;

/**
 * The grants authorization_code and refresh_token for public clients (RFC 6749 section 4.1.3 and 6, RFC 7636). A code
 * or refresh token that comes a second time revokes the whole grant (RFC 6749 section 4.1.2, RFC 9700 section 4.14).
 */
final readonly class TokenEndpoint
{
    /** What came a second time; the grant goes in an action of its own, so the security log has it (AUD-1). */
    private const string REUSED = 'reused';

    public function __construct(
        private OAuthClients $clients,
        private AuthorizationCodes $codes,
        private AgentGrants $grants,
        private AgentConnections $connections,
        private Entrance $entrance,
        private Runner $runner,
    ) {}

    /**
     * @param  array<mixed>  $form  as the client sent it, untrusted
     * @return array<string, string|int>
     *
     * @throws OAuthError
     */
    public function answer(#[SensitiveParameter] array $form): array
    {
        $grantType = $this->text($form, 'grant_type');

        if (! in_array($grantType, ['authorization_code', 'refresh_token'], true)) {
            throw new OAuthError($grantType === null ? 'invalid_request' : 'unsupported_grant_type');
        }

        $client = $this->clients->find($form['client_id'] ?? null) ?? throw new OAuthError('invalid_client', 401);
        $answer = Transaction::run(fn (): array|OAuthError|string => $grantType === 'authorization_code' ? $this->exchange($client, $form) : $this->refresh($client, $form));

        if ($answer === self::REUSED) {
            $token = $this->text($form, $grantType === 'authorization_code' ? 'code' : 'refresh_token');
            // A route of the core, as the pages before signing in: a guest comes in nowhere else.
            try {
                $this->entrance->enterInstallation(EntryPoint::Screen, new Requester(RequesterKind::Guest, 'guest'), fn (): mixed => $this->runner->run(RevokeReusedGrant::class, ['token' => $token]));
            } catch (Refused $refused) {
                // Not found: another request with the same token revoked the grant first, and logged it.
                if ($refused->refusal !== Refused::NOT_FOUND) {
                    throw $refused;
                }
            }

            throw new OAuthError('invalid_grant');
        }

        return is_array($answer) ? $answer : throw $answer;
    }

    /**
     * @param  array<mixed>  $form
     * @return array<string, string|int>|OAuthError|self::REUSED
     */
    private function exchange(OAuthClient $client, #[SensitiveParameter] array $form): array|OAuthError|string
    {
        [$code, $verifier, $redirectUri, $resource] = [$this->text($form, 'code'), $this->text($form, 'code_verifier'), $this->text($form, 'redirect_uri'), $this->text($form, 'resource')];

        if ($code === null || $verifier === null || $redirectUri === null) {
            return new OAuthError('invalid_request');
        }

        $found = $this->codes->find($code);

        if (! $found instanceof OAuthCode) {
            return new OAuthError('invalid_grant');
        }

        // Checked before it counts as used, so a wrong try of a stranger does not spoil the code of the client.
        $isBound = $found->oauth_client_id === $client->id && $found->redirect_uri === $redirectUri && ($resource === null || $resource === $found->resource);

        if ($found->used_at === null && (! $isBound || $this->codes->isExpired($found) || ! Pkce::verifies($verifier, $found->code_challenge))) {
            return new OAuthError('invalid_grant');
        }

        $grant = $this->grants->active($found->agent_grant_id);

        if (! $this->codes->use($found)) {
            return $grant instanceof AgentGrant ? self::REUSED : new OAuthError('invalid_grant');
        }

        return $this->issue($grant, null);
    }

    /**
     * @param  array<mixed>  $form
     * @return array<string, string|int>|OAuthError|self::REUSED
     */
    private function refresh(OAuthClient $client, #[SensitiveParameter] array $form): array|OAuthError|string
    {
        $token = $this->text($form, 'refresh_token');
        $found = $token === null ? null : $this->grants->forRefresh($token);

        if ($found === null) {
            return new OAuthError($token === null ? 'invalid_request' : 'invalid_grant');
        }

        [$grant, $isCurrent, $family] = $found;

        if ($grant->oauth_client_id !== $client->id) {
            return new OAuthError('invalid_grant');
        }

        if (! $isCurrent) {
            return self::REUSED;
        }

        return $this->issue($grant, $family);
    }

    /**
     * Only for the connections that still hold; the others are revoked (ADR-0021).
     *
     * @return array<string, string|int>|OAuthError
     */
    private function issue(?AgentGrant $grant, #[SensitiveParameter] ?string $family): array|OAuthError
    {
        $tokens = $grant instanceof AgentGrant && $this->connections->keepHolding($grant->id) > 0 ? $this->grants->issue($grant, $family) : null;

        if ($tokens === null) {
            return new OAuthError('invalid_grant');
        }

        return ['access_token' => $tokens[0], 'token_type' => 'Bearer', 'expires_in' => AgentGrants::ACCESS_SECONDS, 'refresh_token' => $tokens[1]];
    }

    /** @param  array<mixed>  $form */
    private function text(#[SensitiveParameter] array $form, string $key): ?string
    {
        return is_string($form[$key] ?? null) && $form[$key] !== '' ? $form[$key] : null;
    }
}

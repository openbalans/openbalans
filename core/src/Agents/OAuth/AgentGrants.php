<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

use Illuminate\Support\Facades\Date;
use Openbalans\Core\Models\AgentGrant;
use SensitiveParameter;

/**
 * The only class that reaches agent grants (ADR-0021). The access token is an `obagent_` token of an hour; the refresh
 * token changes on every use. Both are stored as a hash only (HOST-2).
 */
final class AgentGrants
{
    public const int ACCESS_SECONDS = 3600;

    /** From the first tokens on; a refresh does not move it, so a stolen refresh token works at most this long. */
    public const int REFRESH_DAYS = 90;

    private const string ACCESS = 'obagent_';

    private const string REFRESH = '/^obrefresh_([0-9a-f]{32})_[0-9a-f]{64}$/D';

    public function create(int $user, int $client, string $extension, string $label): AgentGrant
    {
        return AgentGrant::query()->create(['user_id' => $user, 'oauth_client_id' => $client, 'extension' => $extension, 'label' => $label]);
    }

    /** Of this person, and not revoked. */
    public function isOwn(int $grant, int $user): bool
    {
        return AgentGrant::query()->whereKey($grant)->where('user_id', $user)->whereNull('revoked_at')->exists();
    }

    public function active(int $grant): ?AgentGrant
    {
        return AgentGrant::query()->whereKey($grant)->whereNull('revoked_at')->lockForUpdate()->first();
    }

    /** Null for a token that is unknown, expired, revoked, or for another extension. */
    public function find(#[SensitiveParameter] string $token, string $extension): ?AgentGrant
    {
        $hash = hash('sha256', $token);
        $grant = str_starts_with($token, self::ACCESS) && strlen($token) <= 100
            ? AgentGrant::query()->where('token_hash', $hash)->where('extension', $extension)->whereNull('revoked_at')->where('access_expires_at', '>', Date::now())->first()
            : null;

        return $grant instanceof AgentGrant && hash_equals((string) $grant->token_hash, $hash) ? $grant : null;
    }

    /**
     * The grant that this refresh token is of, and whether it is its current one. One that is not, was used before.
     *
     * @return array{AgentGrant, bool, string}|null with the family of the token, to rotate within it
     */
    public function forRefresh(#[SensitiveParameter] string $token): ?array
    {
        if (preg_match(self::REFRESH, $token, $parts) !== 1) {
            return null;
        }

        $grant = AgentGrant::query()->where('refresh_family_hash', hash('sha256', $parts[1]))->whereNull('revoked_at')
            ->where('refresh_expires_at', '>', Date::now())->lockForUpdate()->first();

        return $grant instanceof AgentGrant ? [$grant, hash_equals((string) $grant->refresh_token_hash, hash('sha256', $token)), $parts[1]] : null;
    }

    /**
     * New tokens, replacing the ones before. Null when another request changed them first.
     *
     * @param  string|null  $family  of the refresh token that was presented; null for the first tokens
     * @return array{string, string}|null the access token and the refresh token, shown this once
     */
    public function issue(AgentGrant $grant, #[SensitiveParameter] ?string $family = null): ?array
    {
        $isNew = $family === null;
        $family ??= bin2hex(random_bytes(16));
        $access = self::ACCESS.bin2hex(random_bytes(32));
        $refresh = "obrefresh_{$family}_".bin2hex(random_bytes(32));
        $changed = AgentGrant::query()->whereKey($grant->id)->whereNull('revoked_at')
            ->where(fn ($query) => $grant->refresh_token_hash === null ? $query->whereNull('refresh_token_hash') : $query->where('refresh_token_hash', $grant->refresh_token_hash))
            ->update([
                'token_hash' => hash('sha256', $access), 'access_expires_at' => Date::now()->addSeconds(self::ACCESS_SECONDS), 'refresh_token_hash' => hash('sha256', $refresh),
                ...($isNew ? ['refresh_family_hash' => hash('sha256', $family), 'refresh_expires_at' => Date::now()->addDays(self::REFRESH_DAYS)] : []),
            ]);

        return $changed === 1 ? [$access, $refresh] : null;
    }

    public function revoke(AgentGrant $grant): void
    {
        AgentGrant::query()->whereKey($grant->id)->update(['revoked_at' => Date::now()]);
    }
}

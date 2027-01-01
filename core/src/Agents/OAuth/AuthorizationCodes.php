<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

use Illuminate\Support\Facades\Date;
use Openbalans\Core\Models\OAuthCode;
use SensitiveParameter;

/** Single use, five minutes, bound to the client, its address, its PKCE challenge, the resource and the grant (RFC 6749). */
final class AuthorizationCodes
{
    public const int MINUTES = 5;

    public function issue(AuthorizationRequest $request, int $grant): string
    {
        $code = 'obcode_'.bin2hex(random_bytes(32));
        OAuthCode::query()->create([
            'code_hash' => hash('sha256', $code), 'oauth_client_id' => $request->client->id, 'agent_grant_id' => $grant, 'redirect_uri' => $request->redirectUri,
            'code_challenge' => $request->challenge, 'resource' => $request->resource, 'expires_at' => Date::now()->addMinutes(self::MINUTES),
        ]);

        return $code;
    }

    /** Also once it is used or expired, so a second use can be recognised. */
    public function find(#[SensitiveParameter] string $code): ?OAuthCode
    {
        $hash = hash('sha256', $code);
        $found = strlen($code) <= 100 ? OAuthCode::query()->where('code_hash', $hash)->lockForUpdate()->first() : null;

        return $found instanceof OAuthCode && hash_equals($found->code_hash, $hash) ? $found : null;
    }

    public function isExpired(OAuthCode $code): bool
    {
        return ! $code->expires_at->isFuture();
    }

    /** False when another request used it first. */
    public function use(OAuthCode $code): bool
    {
        return OAuthCode::query()->whereKey($code->id)->whereNull('used_at')->update(['used_at' => Date::now()]) === 1;
    }
}

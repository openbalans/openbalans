<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

use SensitiveParameter;

/** Proof Key for Code Exchange with S256 only, as OAuth 2.1 and MCP require (RFC 7636). */
final class Pkce
{
    public static function isChallenge(mixed $challenge): bool
    {
        return is_string($challenge) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge) === 1;
    }

    public static function verifies(#[SensitiveParameter] string $verifier, string $challenge): bool
    {
        if (preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $verifier) !== 1) {
            return false;
        }

        return hash_equals($challenge, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
    }
}

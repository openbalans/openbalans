<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

use RuntimeException;

/** An error of RFC 6749 or RFC 7591, with its fixed code. Sent back to the client only when it has a safe address for it. */
final class OAuthError extends RuntimeException
{
    /**
     * @param  string|null  $redirectUri  where the client hears it; null to show it on our own page, because the address cannot be trusted
     */
    public function __construct(public readonly string $error, public readonly int $status = 400, public readonly ?string $redirectUri = null, public readonly ?string $state = null)
    {
        parent::__construct("OAuth refused: {$error}.");
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use SensitiveParameter;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAttestationResponse;

/** What a passkey sent back, for signing in or for registering, not checked yet. */
final readonly class PasskeyAnswer
{
    public function __construct(
        public string $credentialId,
        #[SensitiveParameter] public string $challenge,
        public AuthenticatorAssertionResponse|AuthenticatorAttestationResponse $response,
    ) {}
}

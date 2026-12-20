<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use SensitiveParameter;
use Webauthn\AuthenticatorAssertionResponse;

/** What a passkey sent back, not checked yet. */
final readonly class PasskeyAnswer
{
    public function __construct(
        public string $credentialId,
        #[SensitiveParameter] public string $challenge,
        public AuthenticatorAssertionResponse $response,
    ) {}
}

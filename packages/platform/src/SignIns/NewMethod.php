<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use SensitiveParameter;

/** What somebody sent to set up one complete method, not checked yet: a password with an app, or a passkey. */
final readonly class NewMethod
{
    public function __construct(
        #[SensitiveParameter] public ?string $password,
        #[SensitiveParameter] public ?string $appSecret,
        #[SensitiveParameter] public ?string $code,
        #[SensitiveParameter] public ?string $passkey,
    ) {}
}

<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use Openbalans\Contracts\Actions\Text;
use SensitiveParameter;

final readonly class StartPasskeyInput implements Input
{
    /** @param  string  $name  which the device shows with the passkey, like the email address */
    public function __construct(
        #[Secret(100)] #[SensitiveParameter] public string $token,
        #[Text(255)] public string $name,
        #[Text(254)] #[SensitiveParameter] public string $email,
    ) {}
}

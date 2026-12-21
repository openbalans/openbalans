<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\Contracts\Actions\Text;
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

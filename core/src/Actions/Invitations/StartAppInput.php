<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class StartAppInput implements Input
{
    /** @param  string  $password  only checked here, so a weak one is known before the app is set up */
    public function __construct(
        #[Secret(100)] #[SensitiveParameter] public string $token,
        #[Text(255)] public string $name,
        #[Text(254)] #[SensitiveParameter] public string $email,
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public string $password,
    ) {}
}

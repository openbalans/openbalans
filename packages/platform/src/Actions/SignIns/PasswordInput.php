<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Platform\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class PasswordInput implements Input
{
    public function __construct(
        #[Text(254)] #[SensitiveParameter] public string $email,
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public string $password,
        #[Secret(50)] #[SensitiveParameter] public string $code,
    ) {}
}

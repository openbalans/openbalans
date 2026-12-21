<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class PasswordInput implements Input
{
    public function __construct(
        #[Text(254)] #[SensitiveParameter] public string $email,
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public string $password,
        #[Secret(50)] #[SensitiveParameter] public string $code,
    ) {}
}

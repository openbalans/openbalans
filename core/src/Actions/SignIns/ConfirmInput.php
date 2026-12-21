<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class ConfirmInput implements Input
{
    public function __construct(
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public string $password,
        #[Secret(50)] #[SensitiveParameter] public string $code,
    ) {}
}

<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use Openbalans\Platform\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class ConfirmInput implements Input
{
    public function __construct(
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public string $password,
        #[Secret(50)] #[SensitiveParameter] public string $code,
    ) {}
}

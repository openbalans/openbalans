<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use Openbalans\Platform\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class StartRecoveryAppInput implements Input
{
    public function __construct(
        #[Secret(100)] #[SensitiveParameter] public string $token,
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public string $password,
    ) {}
}

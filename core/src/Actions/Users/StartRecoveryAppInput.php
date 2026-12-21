<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class StartRecoveryAppInput implements Input
{
    public function __construct(
        #[Secret(100)] #[SensitiveParameter] public string $token,
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public string $password,
    ) {}
}

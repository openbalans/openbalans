<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class StartOwnAppInput implements Input
{
    /** @param  string|null  $password  only checked here, and only for somebody without one */
    public function __construct(#[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public ?string $password = null) {}
}

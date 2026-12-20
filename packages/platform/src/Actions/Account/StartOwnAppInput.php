<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use Openbalans\Platform\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class StartOwnAppInput implements Input
{
    /** @param  string|null  $password  only checked here, and only for somebody without one */
    public function __construct(#[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public ?string $password = null) {}
}

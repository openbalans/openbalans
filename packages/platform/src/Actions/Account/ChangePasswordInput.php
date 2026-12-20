<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use Openbalans\Platform\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class ChangePasswordInput implements Input
{
    /** @param  string  $password  the new one. Laravel trims fields with another name, such as new_password */
    public function __construct(#[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public string $password) {}
}

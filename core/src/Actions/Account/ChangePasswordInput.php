<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class ChangePasswordInput implements Input
{
    /** @param  string  $password  the new one. Laravel trims fields with another name, such as new_password */
    public function __construct(#[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public string $password) {}
}

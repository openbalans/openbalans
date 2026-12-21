<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\SignIns\PasswordPolicy;
use SensitiveParameter;

final readonly class SetAppInput implements Input
{
    /**
     * @param  string  $appSecret  the sealed copy of account.start_app
     * @param  string|null  $password  only for somebody without one
     */
    public function __construct(
        #[Secret(1000)] #[SensitiveParameter] public string $appSecret,
        #[Secret(50)] #[SensitiveParameter] public string $code,
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public ?string $password = null,
    ) {}
}

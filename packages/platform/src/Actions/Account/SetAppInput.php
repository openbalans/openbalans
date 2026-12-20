<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use Openbalans\Platform\SignIns\PasswordPolicy;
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

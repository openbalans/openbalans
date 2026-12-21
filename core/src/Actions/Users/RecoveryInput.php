<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;
use SensitiveParameter;

final readonly class RecoveryInput implements Input
{
    public function __construct(#[Text(254)] #[SensitiveParameter] public string $email) {}
}

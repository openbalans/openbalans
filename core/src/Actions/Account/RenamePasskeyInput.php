<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class RenamePasskeyInput implements Input
{
    public function __construct(public int $passkey, #[Text(100)] public string $name) {}
}

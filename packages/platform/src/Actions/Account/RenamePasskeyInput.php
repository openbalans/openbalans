<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;

final readonly class RenamePasskeyInput implements Input
{
    public function __construct(public int $passkey, #[Text(100)] public string $name) {}
}

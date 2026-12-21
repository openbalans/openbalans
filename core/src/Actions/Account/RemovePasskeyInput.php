<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class RemovePasskeyInput implements Input
{
    public function __construct(public int $passkey) {}
}

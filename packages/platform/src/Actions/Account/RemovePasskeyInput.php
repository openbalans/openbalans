<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Input;

final readonly class RemovePasskeyInput implements Input
{
    public function __construct(public int $passkey) {}
}

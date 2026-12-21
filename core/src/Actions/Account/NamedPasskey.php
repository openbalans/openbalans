<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class NamedPasskey implements Output
{
    public function __construct(public int $passkey, public string $name) {}
}

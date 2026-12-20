<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Output;

final readonly class NamedPasskey implements Output
{
    public function __construct(public int $passkey, public string $name) {}
}

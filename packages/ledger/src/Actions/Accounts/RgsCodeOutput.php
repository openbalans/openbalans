<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Accounts;

use Openbalans\Contracts\Actions\Output;

final readonly class RgsCodeOutput implements Output
{
    public function __construct(public string $version, public string $code) {}
}

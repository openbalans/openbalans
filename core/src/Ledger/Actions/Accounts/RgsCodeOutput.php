<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class RgsCodeOutput implements Output
{
    public function __construct(public string $version, public string $code) {}
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Installation;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class SecurityLogPage implements Output
{
    /** @param  list<SecurityLogEntry>  $entries */
    public function __construct(public array $entries) {}
}

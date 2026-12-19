<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Installation;

use Openbalans\Contracts\Actions\Output;

final readonly class SecurityLogPage implements Output
{
    /** @param  list<SecurityLogEntry>  $entries */
    public function __construct(public array $entries) {}
}

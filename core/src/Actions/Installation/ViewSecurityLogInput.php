<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Installation;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class ViewSecurityLogInput implements Input
{
    /**
     * @param  int|null  $before  the last id of the previous page
     * @param  bool  $withoutReads  leaves out what succeeded without changing or concluding anything, such as reading
     */
    public function __construct(public ?SecurityEventKind $kind = null, public ?int $before = null, public bool $withoutReads = false) {}
}

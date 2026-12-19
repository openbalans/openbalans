<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Output;

final readonly class AdministrationList implements Output
{
    /**
     * @param  list<AdministrationSummary>  $administrations
     * @param  int|null  $next  where the next page starts, for "after"; null on the last one
     */
    public function __construct(public array $administrations, public ?int $next) {}
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class AdministrationList implements Output
{
    /**
     * @param  list<AdministrationSummary>  $administrations
     * @param  int|null  $next  where the next page starts, for "after"; null on the last one
     */
    public function __construct(public array $administrations, public ?int $next) {}
}

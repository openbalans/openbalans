<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Output;

/** All that an administrator sees of an administration. */
final readonly class AdministrationSummary implements Output
{
    /** @param  list<string>  $owners  their names */
    public function __construct(public int $administration, public string $name, public array $owners, public int $members) {}
}

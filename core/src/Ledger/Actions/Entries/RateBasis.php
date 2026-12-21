<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

/** How a rate is quoted. The ECB gives dollars per euro, a bank sometimes euros per dollar. */
enum RateBasis: string
{
    case ForeignPerBase = 'foreign_per_base';
    case BasePerForeign = 'base_per_foreign';
}

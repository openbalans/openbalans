<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

/** How close the base amount of a line is to its amount times the rate (LED-4, ADR-0014). */
enum RateFit
{
    /** Rounded down or up. */
    case Rounded;

    /** Further off, as the one line per currency that takes the rest of the rounding. */
    case TakesRest;

    case DoesNotFit;
}

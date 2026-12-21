<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger;

use function checkdate;
use function preg_match;

/** A date as YYYY-MM-DD, which every database stores and compares the same way. */
final class Day
{
    public static function exists(string $date): bool
    {
        return preg_match('/^([12]\d{3})-(\d{2})-(\d{2})$/D', $date, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}

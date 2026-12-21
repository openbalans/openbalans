<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Journals;

enum JournalType: string
{
    case Sales = 'sales';
    case Purchase = 'purchase';
    case Bank = 'bank';
    case Cash = 'cash';
    case General = 'general';
    case Opening = 'opening';

    /** A bank or cash journal belongs to one account in one currency. */
    public function hasAccount(): bool
    {
        return $this === self::Bank || $this === self::Cash;
    }
}

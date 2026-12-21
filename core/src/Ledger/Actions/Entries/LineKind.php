<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

enum LineKind: string
{
    case Ordinary = 'ordinary';

    /** Between the base amounts of an item and its payment. It has only a base amount. */
    case ExchangeDifference = 'exchange_difference';

    /** Also has only a base amount, on accounts that hold another currency. */
    case Revaluation = 'revaluation';

    public function hasAmount(): bool
    {
        return $this === self::Ordinary;
    }
}

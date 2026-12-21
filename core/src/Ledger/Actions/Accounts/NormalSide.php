<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

/** The side on which the balance is expected. Only for display: it never stops an entry. */
enum NormalSide: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use function in_array;

enum AccountType: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Revenue = 'revenue';
    case Expense = 'expense';

    /** Otherwise it belongs to the profit and loss account. */
    public function isBalanceSheet(): bool
    {
        return in_array($this, [self::Asset, self::Liability, self::Equity], true);
    }

    /** The first letter of the RGS codes that fit. */
    public function rgsLetter(): string
    {
        return $this->isBalanceSheet() ? 'B' : 'W';
    }
}

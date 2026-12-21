<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger;

use Illuminate\Database\Eloquent\Builder;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\Journal;

use function preg_match;
use function strtoupper;

/** The code of an account or journal: capitals, digits, dots, dashes and underscores, so every database compares it the same way. */
final class Code
{
    public static function of(string $code): string
    {
        $code = strtoupper($code);

        // XAF takes at most 35 characters.
        return preg_match('/^[A-Z0-9][A-Z0-9._-]{0,34}$/D', $code) === 1 ? $code : throw new Refused(Refused::INVALID_INPUT, ['code' => 'invalid']);
    }

    /** @param  Builder<Account>|Builder<Journal>  $query */
    public static function refuseTaken(Builder $query, string $code): void
    {
        if ($query->where('code', $code)->exists()) {
            throw LedgerRefusal::of(LedgerRefusal::CODE_TAKEN, 'code');
        }
    }
}

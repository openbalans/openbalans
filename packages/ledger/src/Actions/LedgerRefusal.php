<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions;

use Openbalans\Contracts\Actions\Refused;

/** The codes with which the actions of the ledger refuse, next to those of Refused. */
final class LedgerRefusal
{
    public const string ACCOUNT_BLOCKED = 'account_blocked';

    /** A bank account has one open journal, so every entry of that bank is in one place. */
    public const string ACCOUNT_HAS_JOURNAL = 'account_has_journal';

    /** A bank or cash account is an asset, liability or equity. */
    public const string ACCOUNT_NOT_ON_BALANCE_SHEET = 'account_not_on_balance_sheet';

    public const string ALREADY_SET_UP = 'already_set_up';

    public const string BASE_CURRENCY_NOT_SUPPORTED = 'base_currency_not_supported';

    public const string CODE_TAKEN = 'code_taken';

    /** It has to start on the day after the last year. */
    public const string FISCAL_YEAR_DOES_NOT_CONNECT = 'fiscal_year_does_not_connect';

    /** A period is closed or has an entry. */
    public const string FISCAL_YEAR_IN_USE = 'fiscal_year_in_use';

    public const string FISCAL_YEAR_NOT_LAST = 'fiscal_year_not_last';

    public const string FISCAL_YEAR_TOO_LONG = 'fiscal_year_too_long';

    public const string OPENING_JOURNAL_EXISTS = 'opening_journal_exists';

    /** RGS codes with B are for the balance sheet, those with W for profit and loss. */
    public const string RGS_CODE_DOES_NOT_FIT_TYPE = 'rgs_code_does_not_fit_type';

    public const string TYPE_DOES_NOT_FIT_JOURNAL = 'type_does_not_fit_journal';

    public const string TYPE_DOES_NOT_FIT_RGS_CODE = 'type_does_not_fit_rgs_code';

    /** Names the input field that is the cause (API-4). */
    public static function of(string $refusal, string $field): Refused
    {
        return new Refused($refusal, [$field => $refusal]);
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions;

use Openbalans\Core\Contracts\Actions\Refused;

/** The codes with which the actions of the ledger refuse, next to those of Refused. */
final class LedgerRefusal
{
    public const string ACCOUNT_BLOCKED = 'account_blocked';

    /** A bank account has one open journal, so every entry of that bank is in one place. */
    public const string ACCOUNT_HAS_JOURNAL = 'account_has_journal';

    /** Another journal of this bank or cash account has entries in another currency. */
    public const string ACCOUNT_HAS_OTHER_CURRENCY = 'account_has_other_currency';

    /** A final entry uses it. */
    public const string ACCOUNT_IN_USE = 'account_in_use';

    /** A bank or cash account is an asset, liability or equity. */
    public const string ACCOUNT_NOT_ON_BALANCE_SHEET = 'account_not_on_balance_sheet';

    public const string ACCOUNT_WITHOUT_RGS_CODE = 'account_without_rgs_code';

    public const string ALREADY_SET_UP = 'already_set_up';

    /** Only an exchange difference or revaluation has no amount, and it never has one. */
    public const string AMOUNT_DOES_NOT_FIT_LINE_KIND = 'amount_does_not_fit_line_kind';

    public const string AMOUNT_TOO_LARGE = 'amount_too_large';

    /** On a line in euro both amounts are the same. */
    public const string BASE_AMOUNT_DIFFERS = 'base_amount_differs';

    public const string BASE_AMOUNT_DOES_NOT_FIT_RATE = 'base_amount_does_not_fit_rate';

    public const string BASE_AMOUNT_HAS_OTHER_SIGN = 'base_amount_has_other_sign';

    public const string BASE_CURRENCY_NOT_SUPPORTED = 'base_currency_not_supported';

    public const string CODE_TAKEN = 'code_taken';

    /** A bank or cash account is kept in one currency. */
    public const string CURRENCY_DOES_NOT_FIT_JOURNAL = 'currency_does_not_fit_journal';

    /** Account 1190 ends at zero in euro in every entry. */
    public const string CURRENCY_EXCHANGE_NOT_ZERO = 'currency_exchange_not_zero';

    /** The number of decimals changed since the draft was made. */
    public const string CURRENCY_EXPONENT_DIFFERS = 'currency_exponent_differs';

    public const string CURRENCY_UNKNOWN = 'currency_unknown';

    /** The entry is no longer what the person saw before posting it. */
    public const string ENTRY_CHANGED_SINCE_SEEN = 'entry_changed_since_seen';

    public const string ENTRY_IS_FINAL = 'entry_is_final';

    /** In at least one currency, or in euro. */
    public const string ENTRY_NOT_BALANCED = 'entry_not_balanced';

    /** It has to start on the day after the last year. */
    public const string FISCAL_YEAR_DOES_NOT_CONNECT = 'fiscal_year_does_not_connect';

    /** A period is closed or has an entry. */
    public const string FISCAL_YEAR_IN_USE = 'fiscal_year_in_use';

    public const string FISCAL_YEAR_NOT_LAST = 'fiscal_year_not_last';

    public const string FISCAL_YEAR_TOO_LONG = 'fiscal_year_too_long';

    public const string JOURNAL_BLOCKED = 'journal_blocked';

    public const string JOURNAL_ONLY_FOR_OPENING = 'journal_only_for_opening';

    public const string LINE_WITHOUT_AMOUNT = 'line_without_amount';

    /** For the entry date. */
    public const string NO_FISCAL_YEAR = 'no_fiscal_year';

    public const string OPENING_JOURNAL_EXISTS = 'opening_journal_exists';

    public const string PERIOD_CLOSED = 'period_closed';

    /** A rate comes with its basis, date and source. */
    public const string RATE_INCOMPLETE = 'rate_incomplete';

    public const string RATE_INVALID = 'rate_invalid';

    /** For a line in euro. */
    public const string RATE_NOT_ALLOWED = 'rate_not_allowed';

    /** RGS codes with B are for the balance sheet, those with W for profit and loss. */
    public const string RGS_CODE_DOES_NOT_FIT_TYPE = 'rgs_code_does_not_fit_type';

    /** A used account can only replace its RGS code. */
    public const string RGS_CODE_IN_USE = 'rgs_code_in_use';

    /** This source was offered before, with other content. */
    public const string SOURCE_CONTENT_DIFFERS = 'source_content_differs';

    public const string TOO_FEW_LINES = 'too_few_lines';

    public const string TYPE_DOES_NOT_FIT_JOURNAL = 'type_does_not_fit_journal';

    public const string TYPE_DOES_NOT_FIT_RGS_CODE = 'type_does_not_fit_rgs_code';

    /** Names the input field that is the cause (API-4). */
    public static function of(string $refusal, string $field): Refused
    {
        return new Refused($refusal, [$field => $refusal]);
    }
}

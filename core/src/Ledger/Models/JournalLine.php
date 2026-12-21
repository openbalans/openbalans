<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Openbalans\Core\Administrations\BelongsToAdministration;
use Openbalans\Core\Ledger\Actions\Entries\LineKind;
use Openbalans\Core\Ledger\Actions\Entries\RateBasis;
use Openbalans\Core\Ledger\Entries\ExactRate;

/**
 * @property int $id
 * @property int $administration_id
 * @property int $line_no from 1 within the entry
 * @property LineKind $line_kind
 * @property int $account_id
 * @property int $amount positive is debit
 * @property string $currency
 * @property int $currency_exponent the decimals of the currency when it was entered (ADR-0004)
 * @property int $base_amount
 * @property string|null $rate
 * @property RateBasis|null $rate_basis
 * @property string|null $rate_date as YYYY-MM-DD
 * @property string|null $rate_source
 * @property string|null $description
 * @property-read Account $account
 * @property-read JournalEntry $entry
 */
final class JournalLine extends Model
{
    use BelongsToAdministration;

    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'line_no' => 'integer', 'line_kind' => LineKind::class, 'account_id' => 'integer', 'amount' => 'integer',
            'currency_exponent' => 'integer', 'base_amount' => 'integer', 'rate' => ExactRate::class, 'rate_basis' => RateBasis::class,
        ];
    }
}

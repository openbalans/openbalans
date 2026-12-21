<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Openbalans\Core\Administrations\BelongsToAdministration;
use Openbalans\Core\Ledger\Actions\Journals\JournalType;

/**
 * @property int $id
 * @property int $administration_id
 * @property string $uuid
 * @property string $code see Code. Fixed once a final entry is in it, and no action changes it
 * @property string $name
 * @property JournalType $type
 * @property int|null $offset_account_id the bank or cash account
 * @property string|null $fixed_currency
 * @property CarbonImmutable|null $blocked_at
 * @property-read Account|null $offsetAccount
 */
final class Journal extends Model
{
    use BelongsToAdministration;
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    /** @return list<string> the id for the outside; the key stays a number */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Account, $this> */
    public function offsetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'offset_account_id');
    }

    /** @return HasMany<JournalEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => JournalType::class, 'offset_account_id' => 'integer', 'blocked_at' => 'immutable_datetime'];
    }
}

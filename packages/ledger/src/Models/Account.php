<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Openbalans\Ledger\Actions\Accounts\AccountType;
use Openbalans\Ledger\Actions\Accounts\NormalSide;
use Openbalans\Platform\Administrations\BelongsToAdministration;

/**
 * @property int $id
 * @property int $administration_id
 * @property string $uuid
 * @property string $code see Code
 * @property string $name
 * @property AccountType $type
 * @property NormalSide $normal_side
 * @property CarbonImmutable|null $blocked_at
 * @property-read Collection<int, AccountRgsMapping> $rgsMappings
 */
final class Account extends Model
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

    /** @return HasMany<AccountRgsMapping, $this> */
    public function rgsMappings(): HasMany
    {
        return $this->hasMany(AccountRgsMapping::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => AccountType::class, 'normal_side' => NormalSide::class, 'blocked_at' => 'immutable_datetime'];
    }
}

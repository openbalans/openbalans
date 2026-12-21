<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Openbalans\Core\Administrations\BelongsToAdministration;

use function array_unique;
use function implode;
use function substr;

/**
 * @property int $id
 * @property int $administration_id
 * @property string $uuid
 * @property string $starts_on as YYYY-MM-DD, because the triggers on SQLite refuse a time
 * @property string $ends_on the last day
 * @property string $number_prefix the first part of its entry numbers, see FiscalYears
 * @property-read Collection<int, Period> $periods
 */
final class FiscalYear extends Model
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

    /** As XAF writes it: 2026, or 2026-2027. */
    public function label(): string
    {
        return implode('-', array_unique([substr($this->starts_on, 0, 4), substr($this->ends_on, 0, 4)]));
    }

    public function isLongerThan(int $years): bool
    {
        // From 29 February this counts to 1 March, so the last day is 28 February.
        return $this->ends_on >= new CarbonImmutable($this->starts_on)->addYears($years)->toDateString();
    }

    /** @return HasMany<Period, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(Period::class)->orderBy('number');
    }
}

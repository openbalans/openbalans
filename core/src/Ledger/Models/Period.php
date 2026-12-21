<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\BelongsToAdministration;

/**
 * @property int $id
 * @property int $administration_id
 * @property int $fiscal_year_id
 * @property int $number from 1 within the fiscal year
 * @property string $starts_on as YYYY-MM-DD
 * @property string $ends_on the last day
 * @property string|null $closed_at
 */
final class Period extends Model
{
    use BelongsToAdministration;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fiscal_year_id' => 'integer', 'number' => 'integer'];
    }
}

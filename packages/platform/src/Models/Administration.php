<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Actions\Administrations\LegalForm;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * @property int $id
 * @property string $name
 * @property string $base_currency
 * @property CarbonImmutable|null $first_member_at stays when that member leaves, so nobody gets an administration that was of another
 * @property LegalForm|null $legal_form known once the ledger is set up
 */
final class Administration extends Model
{
    use UsesSingleTable;

    protected $fillable = ['name', 'base_currency', 'legal_form'];

    protected $attributes = ['base_currency' => 'EUR'];

    public static function recordMember(int $administration): void
    {
        self::query()->whereKey($administration)->whereNull('first_member_at')->update(['first_member_at' => Date::now()]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['first_member_at' => 'immutable_datetime', 'legal_form' => LegalForm::class];
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * Takes the place of an app code, once. Use RecoveryCodes.
 *
 * @property int $id
 * @property int $user_id
 * @property string $code_hash the code itself is stored nowhere
 * @property CarbonImmutable|null $used_at
 */
final class RecoveryCode extends Model
{
    use UsesSingleTable;

    protected $guarded = [];

    protected $hidden = ['code_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'used_at' => 'immutable_datetime'];
    }
}

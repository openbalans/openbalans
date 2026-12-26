<?php

declare(strict_types=1);

namespace Openbalans\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\BelongsToAdministration;

/**
 * Rows are only ever added (AUD-1).
 *
 * @property int $id
 * @property int $administration_id
 * @property string $call_id one per call, also when it was tried again
 * @property string $correlation_id
 * @property string|null $requester
 * @property string|null $on_behalf_of
 * @property string|null $extension the package that the requester acted through
 * @property string|null $entry_point
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, array{old: string|int|bool|null, new: string|int|bool|null}>|null $changes
 * @property string|null $reason
 * @property string $result
 * @property string|null $refusal
 * @property CarbonImmutable $occurred_at
 */
final class LoggedAction extends Model
{
    use BelongsToAdministration;

    public $timestamps = false;

    protected $table = 'action_log';

    protected $guarded = [];

    protected function isAppendOnly(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['changes' => 'json:unicode', 'occurred_at' => 'immutable_datetime'];
    }
}

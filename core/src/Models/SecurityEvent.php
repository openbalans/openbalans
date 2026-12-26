<?php

declare(strict_types=1);

namespace Openbalans\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Actions\Installation\SecurityEventKind;
use Openbalans\Core\Administrations\UsesSingleTable;

/**
 * A call outside an administration (AUD-1). Rows are only ever added; only CleanSecurityLog removes them.
 *
 * @property int $id
 * @property SecurityEventKind $kind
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
 * @property string|null $refusal what the caller was told
 * @property string|null $outcome a fixed code for what the caller was not told
 * @property string|null $ip
 * @property string|null $device
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $delete_after null as long as the end is not known
 */
final class SecurityEvent extends Model
{
    use UsesSingleTable;

    public $timestamps = false;

    protected $table = 'security_log';

    protected $guarded = [];

    protected function isAppendOnly(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => SecurityEventKind::class, 'changes' => 'json:unicode',
            'occurred_at' => 'immutable_datetime', 'delete_after' => 'immutable_datetime',
        ];
    }
}

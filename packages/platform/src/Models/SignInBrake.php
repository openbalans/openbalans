<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * Slows down guessing, for one IP address or one email address. Use Brakes.
 *
 * @property string $id
 * @property list<int> $failures when, in seconds since 1970, the oldest first
 * @property CarbonImmutable|null $wait_logged_until
 * @property CarbonImmutable $expires_at
 */
final class SignInBrake extends Model
{
    use UsesSingleTable;

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['failures' => 'array', 'wait_logged_until' => 'immutable_datetime', 'expires_at' => 'immutable_datetime'];
    }
}

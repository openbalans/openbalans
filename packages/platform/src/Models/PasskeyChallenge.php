<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * A random value that a passkey has to sign, once and within a few minutes. Use PasskeyRoute.
 *
 * @property int $id
 * @property string $challenge_hash
 * @property CarbonImmutable $expires_at
 */
final class PasskeyChallenge extends Model
{
    use UsesSingleTable;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
    }
}

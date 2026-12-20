<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * One browser in which a person signed in. Separate from the session, so it can be shown and revoked wherever sessions are kept.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash the token itself is only in the session
 * @property string $method
 * @property CarbonImmutable $confirmed_at when the person last proved who they are
 * @property int $confirm_failures in a row
 * @property CarbonImmutable $last_seen_at at most a minute behind
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $ip
 * @property string|null $device
 * @property CarbonImmutable $created_at
 */
final class SignIn extends Model
{
    use UsesSingleTable;

    public const int IDLE_MINUTES = 60;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    /** @return Builder<self> only those that still work */
    public static function active(): Builder
    {
        return self::query()->whereNull('revoked_at')->where('expires_at', '>', Date::now())->where('last_seen_at', '>', Date::now()->subMinutes(self::IDLE_MINUTES));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'confirm_failures' => 'integer', 'confirmed_at' => 'immutable_datetime', 'last_seen_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }
}

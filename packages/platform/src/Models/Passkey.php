<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * A key on a device or in a password manager of a person. Only the public half is here.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name empty until the person gives it one
 * @property string $credential_id base64url without padding
 * @property string $credential JSON for PasskeyCheck, with the public key and the counter
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable $created_at
 */
final class Passkey extends Model
{
    use UsesSingleTable;

    /** Characters of credential_id. Longer ones do not fit in a unique index of every supported database. */
    public const int MAX_ID = 700;

    protected $guarded = [];

    protected $hidden = ['credential_id', 'credential'];

    /** @return list<string> the credential IDs of a person */
    public static function idsOf(int $user): array
    {
        return array_values(self::query()->where('user_id', $user)->orderBy('id')->get()->map(fn (self $passkey): string => $passkey->credential_id)->all());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'last_used_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}

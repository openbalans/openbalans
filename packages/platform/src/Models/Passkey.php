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
 * @property string $name
 * @property string $credential_id base64url without padding
 * @property string $credential JSON for PasskeyCheck, with the public key and the counter
 * @property CarbonImmutable|null $last_used_at
 */
final class Passkey extends Model
{
    use UsesSingleTable;

    protected $guarded = [];

    protected $hidden = ['credential_id', 'credential'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'last_used_at' => 'immutable_datetime'];
    }
}

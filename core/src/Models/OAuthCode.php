<?php

declare(strict_types=1);

namespace Openbalans\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\UsesSingleTable;

/**
 * An authorization code, single use. Use AuthorizationCodes.
 *
 * @property int $id
 * @property string $code_hash the code itself is stored nowhere
 * @property int $oauth_client_id
 * @property int $agent_grant_id
 * @property string $redirect_uri
 * @property string $code_challenge
 * @property string $resource
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 */
final class OAuthCode extends Model
{
    use UsesSingleTable;

    protected $table = 'oauth_codes';

    protected $fillable = ['code_hash', 'oauth_client_id', 'agent_grant_id', 'redirect_uri', 'code_challenge', 'resource', 'expires_at', 'used_at'];

    protected $hidden = ['code_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['oauth_client_id' => 'integer', 'agent_grant_id' => 'integer', 'expires_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime'];
    }
}

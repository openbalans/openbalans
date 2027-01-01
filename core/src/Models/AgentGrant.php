<?php

declare(strict_types=1);

namespace Openbalans\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\UsesSingleTable;

/**
 * What a person granted an OAuth client at once: one token pair for one agent connection per chosen administration
 * (ADR-0021). No administration of its own, so AgentGrants filters on the person or the token itself.
 *
 * @property int $id
 * @property int $user_id
 * @property int $oauth_client_id
 * @property string $extension
 * @property string $label
 * @property string|null $token_hash
 * @property CarbonImmutable|null $access_expires_at
 * @property string|null $refresh_token_hash
 * @property string|null $refresh_family_hash
 * @property CarbonImmutable|null $refresh_expires_at
 * @property CarbonImmutable|null $revoked_at
 */
final class AgentGrant extends Model
{
    use UsesSingleTable;

    protected $fillable = ['user_id', 'oauth_client_id', 'extension', 'label', 'token_hash', 'access_expires_at', 'refresh_token_hash', 'refresh_family_hash', 'refresh_expires_at', 'revoked_at'];

    protected $hidden = ['token_hash', 'refresh_token_hash', 'refresh_family_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'oauth_client_id' => 'integer', 'access_expires_at' => 'immutable_datetime', 'refresh_expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}

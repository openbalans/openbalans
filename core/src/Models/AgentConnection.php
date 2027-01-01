<?php

declare(strict_types=1);

namespace Openbalans\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\UsesSingleTable;

/**
 * Not limited to an administration, because whoever presents the token has none yet. Use AgentConnections.
 *
 * @property int $id
 * @property int $user_id the person the agent acts for
 * @property int $administration_id
 * @property string $label
 * @property string $token_hash the token itself is stored nowhere
 * @property string $extension the package of the only extension through which its token works
 * @property bool $may_propose
 * @property int|null $agent_grant_id whose tokens it works with, when it was made with OAuth (ADR-0021)
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable $created_at
 */
final class AgentConnection extends Model
{
    use UsesSingleTable;

    protected $fillable = ['user_id', 'administration_id', 'label', 'token_hash', 'extension', 'may_propose', 'agent_grant_id', 'last_used_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'administration_id' => 'integer', 'may_propose' => 'boolean', 'agent_grant_id' => 'integer',
            'last_used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }
}

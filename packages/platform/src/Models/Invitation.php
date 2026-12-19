<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Administrations\UsesSingleTable;
use Openbalans\Platform\Invitations\InvitationPurpose;

/**
 * Not limited to an administration, because whoever opens the link has none yet. Use Invitations and InvitationLinks.
 *
 * @property int $id
 * @property InvitationPurpose $purpose
 * @property int|null $administration_id
 * @property Role|null $role
 * @property list<string>|null $installation_rights
 * @property string|null $email
 * @property string $token_hash the link itself is stored nowhere
 * @property int|null $invited_by
 * @property CarbonImmutable $expires_at the first moment that the link no longer works
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable|null $revoked_at
 */
final class Invitation extends Model
{
    use UsesSingleTable;

    protected $fillable = [
        'purpose', 'administration_id', 'role', 'installation_rights', 'email', 'token_hash', 'invited_by', 'expires_at', 'used_at', 'revoked_at',
    ];

    protected $hidden = ['token_hash', 'email'];

    public function isOpen(): bool
    {
        return $this->used_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'purpose' => InvitationPurpose::class, 'administration_id' => 'integer', 'role' => Role::class, 'installation_rights' => 'array',
            'invited_by' => 'integer', 'expires_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime',
        ];
    }
}

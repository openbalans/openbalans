<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Administrations\UsesSingleTable;
use Openbalans\Platform\Invitations\InvitationPurpose;
use SensitiveParameter;

/**
 * Not limited to an administration, because whoever opens the link has none yet. Use Invitations, InvitationLinks and RecoveryLinks.
 *
 * @property int $id
 * @property InvitationPurpose $purpose
 * @property int|null $administration_id
 * @property Role|null $role
 * @property list<string>|null $installation_rights
 * @property string|null $email
 * @property string $token_hash the link itself is stored nowhere
 * @property int|null $invited_by
 * @property int|null $user_id whose account it recovers; null for an invitation
 * @property int $proof_failures wrong proofs with a recovery link
 * @property CarbonImmutable $expires_at the first moment that the link no longer works
 * @property CarbonImmutable|null $opened_at the first time
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable|null $revoked_at
 */
final class Invitation extends Model
{
    use UsesSingleTable;

    protected $fillable = [
        'purpose', 'administration_id', 'role', 'installation_rights', 'email', 'token_hash', 'invited_by', 'expires_at', 'opened_at', 'used_at', 'revoked_at', 'user_id', 'proof_failures',
    ];

    protected $hidden = ['token_hash', 'email'];

    public function isOpen(): bool
    {
        return $this->used_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** Blocking withdraws every link, but misses one that is made at that moment (SEC-5). */
    public function hasBlockedInviter(): bool
    {
        return $this->invited_by !== null && ! User::mayAct($this->invited_by);
    }

    /** The first administrator fills in their own address. */
    public function isFor(#[SensitiveParameter] string $address): bool
    {
        return $this->email === null || $this->email === $address;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'purpose' => InvitationPurpose::class, 'administration_id' => 'integer', 'role' => Role::class, 'installation_rights' => 'array',
            'invited_by' => 'integer', 'user_id' => 'integer', 'proof_failures' => 'integer', 'expires_at' => 'immutable_datetime', 'opened_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime',
        ];
    }
}

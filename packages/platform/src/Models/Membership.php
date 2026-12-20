<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Openbalans\Platform\Actions\Members\Purpose;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Administrations\BelongsToAdministration;
use Openbalans\Platform\Members\Members;

/**
 * What one user may do in one administration.
 *
 * @property int $id
 * @property int $administration_id
 * @property int $user_id
 * @property Role $role
 * @property Purpose $purpose
 * @property CarbonImmutable|null $expires_at the first moment without access
 * @property CarbonImmutable|null $suspended_at
 * @property bool $suspended_by_recovery without proof, so somebody else may have the account now
 * @property int|null $granted_by
 * @property-read User $user
 */
final class Membership extends Model
{
    use BelongsToAdministration;

    protected $fillable = ['user_id', 'role', 'purpose', 'expires_at', 'suspended_at', 'suspended_by_recovery', 'granted_by'];

    protected $attributes = ['purpose' => 'member', 'suspended_by_recovery' => false];

    /** Checked here too, because a role is also given outside the action that changes it. */
    protected static function booted(): void
    {
        self::saving(function (self $membership): void {
            $brokenRule = Members::brokenRule($membership->role, $membership->purpose, $membership->expires_at !== null);

            if ($brokenRule !== null) {
                throw new LogicException("This membership cannot be stored: {$brokenRule}.");
            }
        });
        self::created(fn (self $membership) => Administration::recordMember($membership->administration_id));
    }

    public function isActive(): bool
    {
        return $this->suspended_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isActiveOwner(): bool
    {
        return $this->role === Role::Owner && $this->isActive();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'role' => Role::class, 'purpose' => Purpose::class,
            'expires_at' => 'immutable_datetime', 'suspended_at' => 'immutable_datetime', 'suspended_by_recovery' => 'boolean', 'granted_by' => 'integer',
        ];
    }
}

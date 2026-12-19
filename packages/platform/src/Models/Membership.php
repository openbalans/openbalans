<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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
 * @property int|null $granted_by
 * @property-read User $user
 */
final class Membership extends Model
{
    use BelongsToAdministration;

    protected $fillable = ['user_id', 'role', 'purpose', 'expires_at', 'suspended_at', 'granted_by'];

    protected $attributes = ['purpose' => 'member'];

    /** Checked here too, because a role is also given outside the action that changes it. */
    protected static function booted(): void
    {
        self::saving(function (self $membership): void {
            $brokenRule = Members::brokenRule($membership->role, $membership->purpose, $membership->expires_at !== null);

            if ($brokenRule !== null) {
                throw new LogicException("This membership cannot be stored: {$brokenRule}.");
            }
        });
    }

    public function isActive(): bool
    {
        return $this->suspended_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * The same rule as isActive(), in a query. An owner never has an end date.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function activeOwners(Builder $query): void
    {
        $query->where('role', Role::Owner)->whereNull('suspended_at')->whereNull('expires_at');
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
            'expires_at' => 'immutable_datetime', 'suspended_at' => 'immutable_datetime', 'granted_by' => 'integer',
        ];
    }
}

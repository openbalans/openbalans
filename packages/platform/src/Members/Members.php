<?php

declare(strict_types=1);

namespace Openbalans\Platform\Members;

use InvalidArgumentException;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Members\MemberOutput;
use Openbalans\Platform\Actions\Members\MemberRefusal;
use Openbalans\Platform\Actions\Members\Purpose;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Models\Membership;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/** What the permissions and the actions on members share. */
final readonly class Members
{
    public function __construct(private CurrentAdministration $administration, private Access $access) {}

    /** The rule that this combination breaks, as a code of MemberRefusal. With plain values, so it does not need a model. */
    public static function brokenRule(Role $role, Purpose $purpose, bool $hasEndDate): ?string
    {
        return match (true) {
            $purpose === Purpose::Support && $role !== Role::Viewer => MemberRefusal::SUPPORT_ONLY_VIEWS,
            $purpose === Purpose::Support && ! $hasEndDate => MemberRefusal::SUPPORT_NEEDS_END_DATE,
            $role === Role::Owner && $hasEndDate => MemberRefusal::OWNER_HAS_END_DATE,
            default => null,
        };
    }

    public function administration(): int
    {
        return $this->administration->id();
    }

    /** @return list<MemberOutput> */
    public function all(): array
    {
        return array_values(Membership::query()->with('user')->oldest('id')->get()->map($this->describe(...))->all());
    }

    /** For an action that changes this member. */
    public function change(int $user): Membership
    {
        return $this->access->lock($this->administration(), $user) ?? throw new Refused(Refused::NOT_FOUND);
    }

    /** Call it after Access::lock(), before this membership stops being an owner. A suspended one counts too, or the administration would be of nobody. Others who are suspended or blocked do not help. */
    public function refuseLastOwner(Membership $membership): void
    {
        if ($membership->role !== Role::Owner) {
            return;
        }

        $others = array_diff(array_keys(array_filter($this->access->owners($membership->administration_id))), [$membership->user_id]);

        if (! User::query()->whereKey($others)->whereNull('blocked_at')->exists()) {
            throw new Refused(MemberRefusal::LAST_OWNER);
        }
    }

    /** Whose account this is, for an action that names somebody by address. */
    public function account(#[SensitiveParameter] string $email): User
    {
        try {
            return User::query()->where('email', User::normalizeEmail($email))->firstOrFail();
        } catch (InvalidArgumentException) {
            throw new Refused(Refused::INVALID_INPUT, ['email' => 'invalid']);
        }
    }

    public function describe(Membership $membership): MemberOutput
    {
        return new MemberOutput(
            $membership->user_id,
            $membership->user->name,
            $membership->role,
            $membership->purpose,
            $membership->expires_at?->toIso8601ZuluString(),
            $membership->suspended_at !== null,
            $membership->suspended_by_recovery,
        );
    }
}

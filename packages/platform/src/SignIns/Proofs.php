<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Openbalans\Platform\Actions\Users\ProofKind;
use Openbalans\Platform\Models\RecoveryCode;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/** One old secret with which somebody shows that an account is theirs, next to a recovery link. */
final readonly class Proofs
{
    /** Over every link, because whoever makes links could otherwise guess without end. Only a recovery starts again. */
    private const int MAX_FAILURES = 10;

    public function __construct(private Passwords $passwords, private RecoveryCodes $codes) {}

    /** @return list<ProofKind> that this person has, and can still use */
    public function kinds(User $user): array
    {
        if ($this->areClosed($user)) {
            return [];
        }

        return array_values(array_filter(ProofKind::cases(), fn (ProofKind $kind): bool => match ($kind) {
            ProofKind::Password => $user->password !== null,
            ProofKind::RecoveryCode => $this->codes->left($user->id) > 0,
        }));
    }

    public function areClosed(User $user): bool
    {
        return $user->proof_failures >= self::MAX_FAILURES;
    }

    /** Lock the user first. */
    public function countFailure(User $user): void
    {
        $user->forceFill(['proof_failures' => $user->proof_failures + 1])->save();
    }

    /** Lock the user first. Does not use a code up, because recovery replaces them all. */
    public function isRight(User $user, ProofKind $kind, #[SensitiveParameter] string $proof): bool
    {
        return match ($kind) {
            ProofKind::Password => $this->passwords->check($proof, $user->password),
            ProofKind::RecoveryCode => $this->codes->find($user->id, $proof) instanceof RecoveryCode,
        };
    }
}

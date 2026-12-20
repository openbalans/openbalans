<?php

declare(strict_types=1);

namespace Openbalans\Platform\Invitations;

use Illuminate\Support\Facades\Date;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Users\ProofKind;
use Openbalans\Platform\Installation\InstallationRights;
use Openbalans\Platform\Models\Invitation;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\Proofs;
use Openbalans\Platform\SignIns\SetupMistake;
use Openbalans\Platform\SignIns\SignInResult;
use SensitiveParameter;

/** Checks and uses up the links to get in again. Everything that ends one locks the installation first, so after that lock the answer of open() is final. */
final readonly class RecoveryLinks
{
    private const int MAX_PROOF_FAILURES = 5;

    public function __construct(private InstallationRights $rights, private Proofs $proofs) {}

    public function open(#[SensitiveParameter] string $token): Invitation
    {
        $link = Invitation::query()->where('token_hash', hash('sha256', $token))->where('purpose', InvitationPurpose::Recovery)->first();
        // Nobody made it when it comes from the server.
        $isGood = $link?->isOpen() === true && User::mayAct((int) $link->user_id) && ! $link->hasBlockedInviter()
            && ($link->invited_by === null || $this->rights->holds($link->invited_by, InstallationRight::ManageInstallation));

        return $isGood ? $link : throw new Refused(LinkFailure::INVALID_LINK);
    }

    /** After the administrations and before the user, as in ADR-0010. */
    public function lock(Invitation $link): Invitation
    {
        return Invitation::query()->lockForUpdate()->findOrFail($link->id);
    }

    /** Refuses a wrong one, and counts it for the link and for the person. Lock both first. */
    public function checkProof(Invitation $link, User $person, ProofKind $kind, #[SensitiveParameter] string $proof, Changes $changes): void
    {
        if ($this->proofs->areClosed($person)) {
            throw new SetupMistake(LinkFailure::INVALID_INPUT, ['proof' => 'unavailable']);
        }

        if ($this->proofs->isRight($person, $kind, $proof)) {
            return;
        }

        $this->proofs->countFailure($person);
        $link->update(['proof_failures' => $link->proof_failures + 1]);

        if ($link->proof_failures < self::MAX_PROOF_FAILURES) {
            throw new SetupMistake(LinkFailure::INVALID_INPUT, ['proof' => 'invalid'], SignInResult::WrongProof);
        }

        $link->update(['revoked_at' => Date::now()]);
        $changes->changed('is_revoked', false, true);

        throw new SetupMistake(LinkFailure::INVALID_LINK, guess: SignInResult::WrongProof);
    }

    public function use(Invitation $link): void
    {
        $link->update(['used_at' => Date::now()]);
    }
}

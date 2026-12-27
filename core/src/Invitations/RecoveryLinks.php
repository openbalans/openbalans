<?php

declare(strict_types=1);

namespace Openbalans\Core\Invitations;

use Illuminate\Support\Facades\Date;
use Openbalans\Core\Actions\Invitations\LinkFailure;
use Openbalans\Core\Actions\Users\ProofKind;
use Openbalans\Core\Administrations\AcrossAdministrations;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Installation\InstallationRights;
use Openbalans\Core\Models\Invitation;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\Proofs;
use Openbalans\Core\SignIns\SetupMistake;
use Openbalans\Core\SignIns\SignInResult;
use SensitiveParameter;

/** Checks and uses up the links to get in again. Everything that ends one locks the installation first, so after that lock the answer of open() is final. */
final readonly class RecoveryLinks
{
    private const int MAX_PROOF_FAILURES = 5;

    public function __construct(private InstallationRights $rights, private Proofs $proofs, private AcrossAdministrations $across) {}

    public function open(#[SensitiveParameter] string $token): Invitation
    {
        $link = $this->across->run(fn (): ?Invitation => Invitation::query()->where('token_hash', hash('sha256', $token))->where('purpose', InvitationPurpose::Recovery)->first());
        // Nobody made it when it comes from the server.
        $isGood = $link?->isOpen() === true && User::mayAct((int) $link->user_id) && ! $link->hasBlockedInviter()
            && ($link->invited_by === null || $this->rights->holds($link->invited_by, InstallationRight::ManageInstallation));

        return $isGood ? $link : throw new Refused(LinkFailure::INVALID_LINK);
    }

    /** After the administrations and before the user, as in ADR-0010. */
    public function lock(Invitation $link): Invitation
    {
        return $this->across->run(fn (): Invitation => Invitation::query()->lockForUpdate()->findOrFail($link->id));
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
        $this->across->run(fn (): bool => $link->update(['proof_failures' => $link->proof_failures + 1]));

        if ($link->proof_failures < self::MAX_PROOF_FAILURES) {
            throw new SetupMistake(LinkFailure::INVALID_INPUT, ['proof' => 'invalid'], SignInResult::WrongProof);
        }

        $this->across->run(fn (): bool => $link->update(['revoked_at' => Date::now()]));
        $changes->changed('is_revoked', false, true);

        throw new SetupMistake(LinkFailure::INVALID_LINK, guess: SignInResult::WrongProof);
    }

    public function use(Invitation $link): void
    {
        $this->across->run(fn (): bool => $link->update(['used_at' => Date::now()]));
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Invitations;

use InvalidArgumentException;
use Openbalans\Core\Actions\Invitations\AcceptedAsNew;
use Openbalans\Core\Actions\Invitations\LinkFailure;
use Openbalans\Core\Actions\SignIns\AppQuestion;
use Openbalans\Core\Actions\SignIns\PasskeyQuestion;
use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\Brakes;
use Openbalans\Core\SignIns\NewMethod;
use Openbalans\Core\SignIns\NewMethods;
use Openbalans\Core\SignIns\RecoveryCodes;
use Openbalans\Core\SignIns\SetupFor;
use Openbalans\Core\SignIns\SetupMistake;
use Openbalans\Core\SignIns\SignInResult;
use Openbalans\Core\SignIns\SignIns;
use SensitiveParameter;

/** People with a link and without an account. Run it through LinkTries. */
final readonly class Newcomers
{
    public function __construct(private InvitationLinks $links, private Brakes $brakes, private NewMethods $methods, private RecoveryCodes $codes, private SignIns $signIns) {}

    public function startPasskey(#[SensitiveParameter] string $token, string $name, #[SensitiveParameter] string $email): PasskeyQuestion
    {
        return $this->methods->startPasskey(SetupFor::link($token), $name, $this->address($token, $email), User::newWebauthnHandle());
    }

    public function startApp(#[SensitiveParameter] string $token, string $name, #[SensitiveParameter] string $email, #[SensitiveParameter] string $password): AppQuestion
    {
        return $this->methods->startApp(SetupFor::link($token), $name, $this->address($token, $email), $password);
    }

    public function accept(#[SensitiveParameter] string $token, string $name, #[SensitiveParameter] string $email, NewMethod $sent, Changes $changes): AcceptedAsNew
    {
        $address = $this->address($token, $email);
        $method = $this->methods->prove($sent, SetupFor::link($token), $name, $address);
        $invitation = $this->links->consume($token, $address);

        // From here on nothing may become an outcome, or half of it would stay.
        $user = new User(['name' => $name, 'email' => $address]);
        $user->forceFill(['invited_by' => $invitation->invited_by]);
        $this->methods->store($user, $method);
        $changes->of('user', $user->id)->changed('invitation', null, $invitation->id)->changed('method', null, $method->name);
        $administration = $this->links->give($invitation, $user->id, $changes);

        $codes = $this->codes->renew($user->id);

        return new AcceptedAsNew($user->id, new SignInOutcome($this->signIns->open($user->id, $method->name), null, null), $codes, $administration, null);
    }

    /**
     * The address, when this link can make an account for it. Locks the address first, so it does not get two accounts at the
     * same time.
     */
    private function address(#[SensitiveParameter] string $token, #[SensitiveParameter] string $email): string
    {
        try {
            $address = User::normalizeEmail($email);
        } catch (InvalidArgumentException) {
            $address = '';
        }

        $this->brakes->lockEmail($address);
        $invitation = $this->links->open($token);

        if ($address === '') {
            throw new SetupMistake(LinkFailure::INVALID_INPUT, ['email' => 'invalid']);
        }

        if (! $invitation->isFor($address)) {
            throw new SetupMistake(LinkFailure::INVALID_LINK, guess: SignInResult::WrongAddress);
        }

        if (User::isTaken($address)) {
            // A link without an address lets somebody try any, so that counts as guessing.
            throw new SetupMistake(LinkFailure::SIGN_IN_FIRST, guess: $invitation->email === null ? SignInResult::TakenAddress : null);
        }

        return $address;
    }
}

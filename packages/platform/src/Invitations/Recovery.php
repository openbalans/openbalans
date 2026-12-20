<?php

declare(strict_types=1);

namespace Openbalans\Platform\Invitations;

use Openbalans\Contracts\Actions\Changes;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\SignIns\AppQuestion;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\Users\ProofKind;
use Openbalans\Platform\Actions\Users\Recovered;
use Openbalans\Platform\Actions\Users\RecoverInput;
use Openbalans\Platform\Members\Access;
use Openbalans\Platform\Models\Installation;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\NewMethod;
use Openbalans\Platform\SignIns\NewMethods;
use Openbalans\Platform\SignIns\ProvenMethod;
use Openbalans\Platform\SignIns\RecoveryCodes;
use Openbalans\Platform\SignIns\SetupFor;
use Openbalans\Platform\SignIns\SetupMistake;
use Openbalans\Platform\SignIns\SignIns;
use SensitiveParameter;

/** People with a recovery link, who cannot sign in. Run it through LinkTries. */
final readonly class Recovery
{
    public function __construct(
        private RecoveryLinks $links, private Invitations $invitations, private Access $access, private NewMethods $methods,
        private RecoveryCodes $codes, private SignIns $signIns,
    ) {}

    public function startApp(#[SensitiveParameter] string $token, #[SensitiveParameter] string $password): AppQuestion
    {
        $person = $this->person($token);

        return $this->methods->startApp(SetupFor::link($token), $person->name, $person->email, $password);
    }

    /** With a new handle and no name or list of passkeys, because whoever has the link may learn none of those yet. */
    public function startPasskey(#[SensitiveParameter] string $token): PasskeyQuestion
    {
        $email = $this->person($token)->email;

        return $this->methods->startPasskey(SetupFor::link($token), $email, $email, User::newWebauthnHandle());
    }

    /** Proves the new method before the locks, and checks the old proof before anything changes. */
    public function recover(RecoverInput $input, Changes $changes): Recovered
    {
        $person = $this->person($input->token);
        $this->checkChoice($input);
        $sent = new NewMethod($input->password, $input->appSecret, $input->code, $input->passkey);
        $method = $this->methods->prove($sent, SetupFor::link($input->token), $person->name, $person->email);
        Installation::lock();
        $link = $this->links->open($input->token);

        // A choice that is written out. A wrong or forgotten proof never ends up here.
        $suspended = $input->withoutProof ? $this->access->suspendAll($person->id) : [];
        $link = $this->links->lock($link);

        if ($input->proofKind instanceof ProofKind && $input->proof !== null) {
            $this->links->checkProof($link, $this->lock($person), $input->proofKind, $input->proof, $changes);
        }

        $changes->of('user', $person->id)->changed('recovery_link', $link->id, null)
            ->changed('proof', null, $input->proofKind->value ?? 'none')->changed('method', null, $method->name);
        $this->links->use($link);

        if ($input->withoutProof) {
            $changes->changed('suspended_in', null, implode(',', $suspended) ?: null);
            $this->invitations->withdrawOfUser($person->id, $changes);
        }

        return $this->replace($this->lock($person), $method, count($suspended));
    }

    private function replace(User $person, ProvenMethod $method, int $suspended): Recovered
    {
        $this->methods->replaceAll($person, $method);
        $codes = $this->codes->renew($person->id);
        $this->signIns->revokeAll($person->id);

        return new Recovered(new SignInOutcome($this->signIns->open($person->id, $method->name), null, null), $codes, $suspended, null);
    }

    private function person(#[SensitiveParameter] string $token): User
    {
        return User::query()->findOrFail($this->links->open($token)->user_id);
    }

    private function lock(User $person): User
    {
        return User::query()->lockForNoKeyUpdate()->findOrFail($person->id);
    }

    private function checkChoice(RecoverInput $input): void
    {
        $fields = $input->withoutProof
            ? ['withoutProof' => $input->proofKind instanceof ProofKind || $input->proof !== null ? 'choose_one' : null]
            : ['proofKind' => $input->proofKind instanceof ProofKind ? null : 'required', 'proof' => $input->proof === null ? 'required' : null];
        $fields = array_filter($fields, is_string(...));

        if ($fields !== []) {
            throw new SetupMistake(LinkFailure::INVALID_INPUT, $fields);
        }
    }
}

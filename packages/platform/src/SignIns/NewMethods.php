<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Support\Facades\Date;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\SignIns\AppQuestion;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;
use Openbalans\Platform\Models\Passkey;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/** Sets up a complete method (SEC-1): nothing is stored before it has worked once, so nobody ends up with half of one. */
final readonly class NewMethods
{
    public function __construct(
        private PasswordPolicy $policy, private Passwords $passwords, private AppSecrets $secrets, private Totp $totp,
        private PasskeyChallenges $challenges, private PasskeyCheck $check,
    ) {}

    /**
     * The step between choosing a password and the code of the app.
     *
     * @param  string|null  $password  null for somebody who has one and only replaces the app
     */
    public function startApp(SetupFor $for, string $name, #[SensitiveParameter] string $email, #[SensitiveParameter] ?string $password): AppQuestion
    {
        if ($password !== null) {
            $this->checkPassword($password, $name, $email);
        }

        return $this->secrets->make($for, $email);
    }

    /** @param  list<string>  $known  IDs of the passkeys of this person, because a device would replace its own one */
    public function startPasskey(SetupFor $for, string $name, #[SensitiveParameter] string $email, string $handle, array $known = []): PasskeyQuestion
    {
        return new PasskeyQuestion($this->check->registration($this->challenges->make(ChallengePurpose::Register, $for, $handle), $handle, $name, $email, $known));
    }

    /** Takes as long as making a hash, so call it before locking what others wait for. */
    public function prove(NewMethod $sent, SetupFor $for, string $name, #[SensitiveParameter] string $email): ProvenMethod
    {
        $ofPassword = ['password' => $sent->password, 'appSecret' => $sent->appSecret, 'code' => $sent->code];

        if ($sent->passkey !== null) {
            return array_filter($ofPassword, is_string(...)) === [] ? $this->provePasskey($sent->passkey, $for) : throw $this->mistake(['passkey' => 'choose_one']);
        }

        if ($sent->password === null || $sent->appSecret === null || $sent->code === null) {
            throw $this->mistake(array_map(fn (): string => 'required', array_filter($ofPassword, is_null(...))));
        }

        $this->checkPassword($sent->password, $name, $email);
        $app = $this->proveApp($sent->appSecret, $sent->code, $for);

        return new ProvenMethod('password', [...$this->chosen($sent->password), ...$app->user]);
    }

    /** Only for somebody who has a password. The new app also ends the count of wrong codes of the old one. */
    public function proveApp(#[SensitiveParameter] string $appSecret, #[SensitiveParameter] string $code, SetupFor $for): ProvenMethod
    {
        $secret = $this->secrets->open($appSecret, $for) ?? throw $this->mistake(['appSecret' => 'expired']);
        $window = $this->totp->window($secret, $code, null) ?? throw $this->mistake(['code' => 'invalid'], SignInResult::WrongCode);

        return new ProvenMethod('password', ['totp_secret' => $secret, 'totp_confirmed_at' => Date::now(), 'totp_last_window' => $window, 'code_failures' => 0]);
    }

    /** Only for somebody who has an app. */
    public function newPassword(#[SensitiveParameter] string $password, string $name, #[SensitiveParameter] string $email): ProvenMethod
    {
        $this->checkPassword($password, $name, $email);

        return new ProvenMethod('password', $this->chosen($password));
    }

    /**
     * For a new user too.
     *
     * @param  string  $passkeyName  empty when nobody has given it one yet
     */
    public function store(User $user, ProvenMethod $method, string $passkeyName = ''): ?Passkey
    {
        $user->forceFill($method->user)->save();

        return $method->passkey === null ? null : Passkey::query()->create([...$method->passkey, 'user_id' => $user->id, 'name' => $passkeyName]);
    }

    /** For recovery: nothing of the old methods is left, whoever had them. Lock the user first. */
    public function replaceAll(User $user, ProvenMethod $method): void
    {
        $user->forceFill([...User::WITHOUT_PASSWORD, 'proof_failures' => 0]);
        Passkey::query()->where('user_id', $user->id)->delete();
        $this->store($user, $method);
    }

    private function provePasskey(#[SensitiveParameter] string $json, SetupFor $for): ProvenMethod
    {
        $answer = $this->check->read($json);
        $handle = $answer instanceof PasskeyAnswer ? $this->challenges->take($answer->challenge, ChallengePurpose::Register, $for)?->webauthn_handle : null;

        if (! $answer instanceof PasskeyAnswer || $handle === null) {
            throw $this->mistake(['passkey' => 'invalid'], SignInResult::NoChallenge);
        }

        $passkey = $this->check->register($answer, $handle) ?? throw $this->mistake(['passkey' => 'invalid'], SignInResult::WrongPasskey);

        // Two at the same moment can both pass here. The unique index then refuses the second, and everything it did is undone.
        if (Passkey::query()->where('credential_id', $passkey['credential_id'])->exists()) {
            throw $this->mistake(['passkey' => 'in_use'], SignInResult::KnownPasskey);
        }

        return new ProvenMethod('passkey', ['webauthn_handle' => $handle], $passkey);
    }

    /** @return array<string, mixed> */
    private function chosen(#[SensitiveParameter] string $password): array
    {
        return ['password' => $this->passwords->hash($password), 'password_set_at' => Date::now()];
    }

    private function checkPassword(#[SensitiveParameter] string $password, string $name, #[SensitiveParameter] string $email): void
    {
        $problem = $this->policy->problem($password, $name, $email);

        if ($problem !== null) {
            throw $this->mistake(['password' => $problem]);
        }
    }

    /** @param  array<string, string>  $fields */
    private function mistake(array $fields, ?SignInResult $guess = null): SetupMistake
    {
        return new SetupMistake(Refused::INVALID_INPUT, $fields, $guess);
    }
}

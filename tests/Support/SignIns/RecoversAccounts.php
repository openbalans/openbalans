<?php

declare(strict_types=1);

namespace Tests\Support\SignIns;

use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\SignIns\SignInWithPasskey;
use Openbalans\Platform\Actions\SignIns\StartPasskey;
use Openbalans\Platform\Actions\Users\CreateRecoveryLink;
use Openbalans\Platform\Actions\Users\Recover;
use Openbalans\Platform\Actions\Users\Recovered;
use Openbalans\Platform\Actions\Users\StartRecoveryApp;
use Openbalans\Platform\Actions\Users\StartRecoveryPasskey;
use Openbalans\Platform\Models\User;
use ParagonIE\ConstantTime\Base64UrlSafe;

/** Eva administers the installation and makes recovery links. */
trait RecoversAccounts
{
    use AcceptsInvitations;

    protected const string NEW_PASSWORD = 'another invented horse';

    /** The token of a new link. */
    protected function recoveryLink(User $user): string
    {
        return $this->askOutside($this->eva, CreateRecoveryLink::class, ['user' => $user->id])->token;
    }

    /** @return array<string, string> a new password and app */
    protected function newAppFor(string $token): array
    {
        $app = $this->askOutside($this->guest(), StartRecoveryApp::class, ['token' => $token, 'password' => self::NEW_PASSWORD])->app;

        return ['password' => self::NEW_PASSWORD, 'appSecret' => $app->sealedSecret, 'code' => $this->code(secret: $app->secret)];
    }

    /** @return array<string, string> */
    protected function newPasskeyFor(string $token, FakePasskey $passkey = new FakePasskey): array
    {
        return ['passkey' => $passkey->register($this->askOutside($this->guest(), StartRecoveryPasskey::class, ['token' => $token])->passkey->options)];
    }

    /** @param  array<string, mixed>  $input */
    protected function recover(string $token, array $input): Recovered
    {
        return $this->askOutside($this->guest(), Recover::class, ['token' => $token, ...$input]);
    }

    protected function signInWithPasskey(FakePasskey $passkey, ?string $handle = null): SignInOutcome
    {
        $options = $this->askOutside($this->guest(), StartPasskey::class)->options;

        return $this->askOutside($this->guest(), SignInWithPasskey::class, ['answer' => $passkey->answer($options, handle: $handle === null ? null : Base64UrlSafe::decodeNoPadding($handle))]);
    }
}

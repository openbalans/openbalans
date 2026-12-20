<?php

declare(strict_types=1);

namespace Tests\Support\SignIns;

use Openbalans\Platform\Actions\Administrations\CreateForOwner;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Installation\StartInstallation;
use Openbalans\Platform\Actions\Invitations\AcceptAsNew;
use Openbalans\Platform\Actions\Invitations\AcceptedAsNew;
use Openbalans\Platform\Actions\Invitations\StartAppForLink;
use Openbalans\Platform\Actions\Invitations\StartPasskeyForLink;
use Openbalans\Platform\Actions\Members\InviteMember;
use Openbalans\Platform\Actions\Users\InviteUser;
use Openbalans\Platform\Models\GrantedRight;

/** Frits gets a link, and has no account yet. Anna and Bram can sign in, see HasSignIns. */
trait AcceptsInvitations
{
    use HasSignIns;

    protected const string FRITS = 'frits@example.org';

    protected function setUpInvitations(): void
    {
        $this->setUpSignIns();
        $this->signInFreshly();
        config(['app.url' => 'http://localhost']);
    }

    /** The token of a new link, for any purpose. */
    protected function link(string $purpose = 'member', string $email = self::FRITS): string
    {
        if ($purpose === 'install') {
            GrantedRight::query()->delete();
        }

        $output = match ($purpose) {
            'member' => $this->ask($this->anna, InviteMember::class, ['email' => $email, 'role' => 'bookkeeper']),
            'first_owner' => $this->askOutside($this->eva, CreateForOwner::class, ['name' => 'Cafe C', 'ownerEmail' => $email]),
            'user' => $this->askOutside($this->eva, InviteUser::class, ['email' => $email, 'createAdministrations' => true]),
            'install' => $this->askOutside($this->command(), StartInstallation::class, [], EntryPoint::Command),
        };

        return $output->token;
    }

    /** @return array<string, string> everything for an account with a password and an app */
    protected function withApp(string $token, string $email = self::FRITS, string $password = self::PASSWORD): array
    {
        $app = $this->askOutside($this->guest(), StartAppForLink::class, ['token' => $token, 'name' => 'Frits', 'email' => $email, 'password' => $password])->app;

        return ['token' => $token, 'name' => 'Frits', 'email' => $email, 'password' => $password, 'appSecret' => $app->sealedSecret, 'code' => $this->code(secret: $app->secret)];
    }

    /** @return array<string, string> everything for an account with a passkey */
    protected function withPasskey(string $token, string $email = self::FRITS, FakePasskey $passkey = new FakePasskey): array
    {
        return ['token' => $token, 'name' => 'Frits', 'email' => $email, 'passkey' => $passkey->register($this->passkeyOptions($token, $email))];
    }

    protected function passkeyOptions(string $token, string $email = self::FRITS): string
    {
        return $this->askOutside($this->guest(), StartPasskeyForLink::class, ['token' => $token, 'name' => 'Frits', 'email' => $email])->passkey->options;
    }

    /** @param  array<string, string>  $input */
    protected function accept(array $input): AcceptedAsNew
    {
        return $this->askOutside($this->guest(), AcceptAsNew::class, $input);
    }
}

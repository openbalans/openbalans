<?php

declare(strict_types=1);

namespace Tests\Support\SignIns;

use Illuminate\Support\Facades\DB;
use Openbalans\Platform\Actions\Account\SetApp;
use Openbalans\Platform\Actions\Account\StartOwnApp;
use Openbalans\Platform\Actions\Account\StartOwnPasskey;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\Models\User;

/** Anna is signed in twice, with the password and app of HasSignIns. The second sign-in is the one she uses. */
trait ManagesAccount
{
    use HasSignIns;

    protected const string NEW_PASSWORD = 'another invented horse';

    protected SignIn $other;

    protected SignIn $current;

    protected function setUpAccount(): void
    {
        $this->setUpSignIns();
        config(['app.url' => 'http://localhost']);
        $this->other = $this->signedIn($this->anna);
        $this->current = $this->signedIn($this->anna);
    }

    /** @param  array<string, mixed>  $input */
    protected function change(string $action, array $input = []): mixed
    {
        return $this->askOutside($this->anna, $action, $input);
    }

    /** Somebody who accepted an invitation with a passkey. */
    protected function onlyPasskey(User $user, FakePasskey $passkey): void
    {
        $user->forceFill(['password' => null, 'totp_secret' => null, 'totp_confirmed_at' => null])->save();
        $passkey->belongsTo($user);
    }

    /** @return array{appSecret: string, code: string, password?: string} everything for a new app, and the secret it has */
    protected function newApp(?string $password = null, ?string &$secret = null): array
    {
        $input = $password === null ? [] : ['password' => $password];
        $app = $this->change(StartOwnApp::class, $input);
        $secret = $app->secret;

        return ['appSecret' => $app->sealedSecret, 'code' => $this->code(secret: $app->secret), ...$input];
    }

    protected function setApp(?string $password = null): SignInOutcome
    {
        return $this->change(SetApp::class, $this->newApp($password));
    }

    protected function ownPasskeyOptions(): string
    {
        return $this->change(StartOwnPasskey::class)->options;
    }

    /** This sign-in got the new token and is as fresh as before, and the other one ended. */
    protected function expectOnlyThisSignIn(?string $token): void
    {
        $rows = DB::table('sign_ins')->orderBy('id')->get()->keyBy('id');

        expect($token)->not->toBeNull()
            ->and($rows[$this->current->id]->token_hash)->toBe(hash('sha256', (string) $token))->not->toBe($this->current->token_hash)
            ->and(substr((string) $rows[$this->current->id]->confirmed_at, 0, 19))->toBe('2026-12-19 12:00:00')
            ->and($rows[$this->current->id]->revoked_at)->toBeNull()->and($rows[$this->other->id]->revoked_at)->not->toBeNull();
    }

    protected function expectSignInsUnchanged(): void
    {
        expect(DB::table('sign_ins')->whereNotNull('revoked_at')->count())->toBe(0)
            ->and(DB::table('sign_ins')->where('id', $this->current->id)->value('token_hash'))->toBe($this->current->token_hash);
    }
}

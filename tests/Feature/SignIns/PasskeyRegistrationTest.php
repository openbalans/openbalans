<?php

declare(strict_types=1);

use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Invitations\StartPasskeyForLink;
use Openbalans\Platform\Actions\Invitations\StartPasskeyOutcome;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\SignIns\SignInWithPasskey;
use Openbalans\Platform\Actions\SignIns\StartPasskey;
use Openbalans\Platform\Models\User;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\SignIns\AcceptsInvitations;
use Tests\Support\SignIns\FakePasskey;

pest()->use(AcceptsInvitations::class);

beforeEach(function (): void {
    $this->setUpInvitations();
    $this->token = $this->link();
    $this->passkey = new FakePasskey;
    $this->signIn = function (string $handle, int $counter = 0): SignInOutcome {
        $options = $this->askOutside($this->guest(), StartPasskey::class)->options;

        return $this->askOutside($this->guest(), SignInWithPasskey::class, ['answer' => $this->passkey->answer($options, counter: $counter, handle: Base64UrlSafe::decodeNoPadding($handle))]);
    };
    $this->expectRefused = function (array $input, string $reason, string $code = 'invalid'): void {
        expect($this->accept($input)->failure)->toEqual(new LinkFailure(LinkFailure::INVALID_INPUT, null, ['passkey' => $code]))
            ->and($this->securityLog()->last()->outcome)->toBe($reason)
            ->and(DB::table('users')->where('email', self::FRITS)->exists())->toBeFalse()->and(DB::table('invitations')->value('used_at'))->toBeNull();
    };
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    Event::listen(JobProcessing::class, fn () => $this->visit());
    SameEverywhere::prove(
        StartPasskeyForLink::class, ['token' => $this->token, 'name' => 'Frits', 'email' => self::FRITS],
        new StartPasskeyOutcome(new PasskeyQuestion(''), null), generated: ['passkey'], isLogged: false,
    );
});

it('asks for a passkey that checks the person and knows who it is for (SEC-1)', function (): void {
    $options = json_decode($this->passkeyOptions($this->token), true);

    expect($options['rp'])->toMatchArray(['id' => 'localhost'])->and($options['user'])->toMatchArray(['name' => self::FRITS, 'displayName' => 'Frits'])
        ->and(strlen(Base64UrlSafe::decodeNoPadding($options['user']['id'])))->toBe(32)
        ->and($options['authenticatorSelection'])->toMatchArray(['userVerification' => 'required', 'residentKey' => 'required'])
        ->and($options['attestation'])->toBe('none')->and(array_column($options['pubKeyCredParams'], 'alg'))->toBe([-7, -257])
        ->and(strlen((string) $options['challenge']))->toBe(43)->and($options['timeout'])->toBe(300_000);
});

it('makes an account with a passkey, which signs in after that (example 31)', function (): void {
    $outcome = $this->accept($this->withPasskey($this->token, passkey: $this->passkey));
    $user = $this->stored(User::query()->where('email', self::FRITS)->sole());
    $passkey = DB::table('passkeys')->sole();

    expect($outcome->failure)->toBeNull()->and($outcome->recoveryCodes)->toHaveCount(10)
        ->and([$user->password, $user->totp_secret])->toBe([null, null])
        ->and([(int) $passkey->user_id, $passkey->credential_id])->toBe([(int) $user->id, Base64UrlSafe::encodeUnpadded($this->passkey->id)])
        ->and(DB::table('sign_ins')->value('method'))->toBe('passkey')
        ->and(DB::table('passkey_challenges')->count())->toBe(0)
        ->and(($this->signIn)($user->webauthn_handle, counter: 1)->token)->not->toBeNull()
        ->and(($this->signIn)(Base64UrlSafe::encodeUnpadded(random_bytes(32)), counter: 2)->token)->toBeNull();
});

it('refuses every other answer, and counts it (example 32)', function (array $change): void {
    $input = $this->withPasskey($this->token);
    ($this->expectRefused)([...$input, 'passkey' => $this->passkey->register($this->passkeyOptions($this->token), ...$change)], 'wrong_passkey');

    expect(json_decode((string) DB::table('sign_in_brakes')->where('id', 'ip:link:192.0.2.1')->value('failures'), true))->toHaveCount(1);
})->with([
    'without a check of the person' => [['isVerified' => false]],
    'without the person' => [['isPresent' => false]],
    'another website' => [['origin' => 'https://evil.example.com']],
    'another RP ID' => [['website' => 'evil.example.com']],
    'an answer for signing in' => [['type' => 'webauthn.get']],
    'another algorithm' => [['algorithm' => "\x27"]],
]);

it('takes a challenge once, and only for five minutes (example 32)', function (): void {
    $input = $this->withPasskey($this->token);
    $wrong = [...$input, 'passkey' => $this->passkey->register($options = $this->passkeyOptions($this->token), isVerified: false)];
    $this->accept($wrong);
    ($this->expectRefused)([...$input, 'passkey' => $this->passkey->register($options)], 'no_challenge');

    $this->travel(5)->minutes();
    ($this->expectRefused)($input, 'no_challenge');
});

it('takes a challenge only for what and whom it was made (examples 32 and 33)', function (): void {
    $forOther = $this->passkeyOptions($this->link('user', 'greet@example.org'), 'greet@example.org');
    $forSigningIn = $this->askOutside($this->guest(), StartPasskey::class)->options;
    $input = ['token' => $this->token, 'name' => 'Frits', 'email' => self::FRITS];

    foreach ([$forOther, $forSigningIn] as $options) {
        ($this->expectRefused)([...$input, 'passkey' => $this->passkey->register($options)], 'no_challenge');
    }

    $this->passkey->belongsTo($this->anna);
    $answer = $this->passkey->answer($this->passkeyOptions($this->token));
    expect($this->askOutside($this->guest(), SignInWithPasskey::class, ['answer' => $answer])->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->securityLog()->last()->outcome)->toBe('no_challenge');
});

it('refuses a passkey of somebody else without saying whose (example 33)', function (): void {
    $this->passkey->belongsTo($this->anna);

    ($this->expectRefused)($this->withPasskey($this->token, passkey: $this->passkey), 'known_passkey', 'in_use');
});

it('refuses an ID that does not fit the column', function (int $bytes, bool $fits): void {
    $input = $this->withPasskey($this->token, passkey: new FakePasskey(random_bytes($bytes)));

    $fits ? expect($this->accept($input)->failure)->toBeNull() : ($this->expectRefused)($input, 'wrong_passkey');
})->with([[525, true], [526, false]]);

it('refuses what is no answer', function (string $answer): void {
    ($this->expectRefused)(['token' => $this->token, 'name' => 'Frits', 'email' => self::FRITS, 'passkey' => $answer], 'no_challenge');
})->with(['made up', '{"id":"a"}']);

it('gives no challenge for a link that does not work, an address with an account, or a server without passkeys (example 36)', function (): void {
    $start = fn (array $input = []): StartPasskeyOutcome => $this->askOutside($this->guest(), StartPasskeyForLink::class, ['token' => $this->token, 'name' => 'Frits', 'email' => self::FRITS, ...$input]);

    expect($start(['token' => 'made up'])->failure->code)->toBe(LinkFailure::INVALID_LINK)
        ->and($start(['token' => $this->link('user', 'bram@example.org'), 'email' => 'bram@example.org'])->failure->code)->toBe(LinkFailure::SIGN_IN_FIRST)
        ->and(DB::table('passkey_challenges')->count())->toBe(0);

    config(['app.url' => 'https://192.0.2.1']);
    expect($this->refusal($start)->refusal)->toBe(StartPasskey::UNAVAILABLE);
});

it('gives every person a handle of their own', function (): void {
    $handles = DB::table('users')->pluck('webauthn_handle');

    expect($handles->unique())->toHaveCount(5)->and($handles->every(fn (string $handle): bool => strlen(Base64UrlSafe::decodeNoPadding($handle)) === 32))->toBeTrue();
});

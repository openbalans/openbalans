<?php

declare(strict_types=1);

use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Account\RenewRecoveryCodes;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\SignIns\ConfirmWithPasskey;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\SignIns\SignInWithPasskey;
use Openbalans\Platform\Actions\SignIns\StartPasskey;
use Openbalans\Platform\Actions\SignIns\StartPasskeyConfirmation;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\SignIns\FakePasskey;
use Tests\Support\SignIns\ManagesAccount;

pest()->use(ManagesAccount::class);

beforeEach(function (): void {
    $this->setUpAccount();
    $this->passkey = new FakePasskey;
    $this->onlyPasskey($this->anna, $this->passkey);
    $this->question = fn (): string => $this->change(StartPasskeyConfirmation::class)->options;
    $this->confirm = fn (string $answer): SignInOutcome => $this->change(ConfirmWithPasskey::class, ['answer' => $answer]);
    $this->expectFailed = function (string $answer, string $reason): void {
        expect(($this->confirm)($answer))->toEqual(new SignInOutcome(null, SignInOutcome::FAILED, null))
            ->and($this->securityLog()->last()->outcome)->toBe($reason)
            ->and((int) DB::table('sign_ins')->where('id', $this->current->id)->value('confirm_failures'))->toBe(1);
        $this->expectSignInsUnchanged();
    };
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $anna = new Requester(RequesterKind::User, (string) $this->anna->id);
    $answer = $this->passkey->answer(($this->question)());
    Event::listen(JobProcessing::class, fn () => $this->visit($this->current));

    SameEverywhere::prove(StartPasskeyConfirmation::class, [], new PasskeyQuestion(''), generated: ['options'], requester: $anna);
    SameEverywhere::prove(ConfirmWithPasskey::class, ['answer' => $answer], new SignInOutcome('', null, null), generated: ['token'], requester: $anna);
});

it('makes this sign-in fresh again for somebody without a password (SEC-3)', function (): void {
    $this->travel(6)->minutes();
    $change = fn (): mixed => $this->change(RenewRecoveryCodes::class);
    expect($this->refusal($change)->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN);
    DB::table('sign_ins')->where('id', $this->current->id)->update(['confirm_failures' => 4]);

    $token = ($this->confirm)($this->passkey->answer(($this->question)()))->token;
    $row = DB::table('sign_ins')->where('id', $this->current->id)->sole();
    $log = $this->securityLog()->last();
    expect($row->token_hash)->toBe(hash('sha256', (string) $token))->and((int) $row->confirm_failures)->toBe(0)
        ->and(DB::table('sign_ins')->whereNotNull('revoked_at')->count())->toBe(0)
        ->and([$log->kind, $log->action, $log->outcome, $log->subject_type, $log->subject_id])->toBe(['sign_in', 'sign_in.confirm_with_passkey', 'accepted', 'sign_in', (string) $this->current->id])
        ->and(DB::table('passkeys')->value('last_used_at'))->not->toBeNull()
        ->and($change()->recoveryCodes)->toHaveCount(10);
});

it('names the passkeys of this person only', function (): void {
    new FakePasskey()->belongsTo($this->bram);

    expect(array_column(json_decode(($this->question)(), true)['allowCredentials'], 'id'))->toBe([Base64UrlSafe::encodeUnpadded($this->passkey->id)]);
});

it('does not confirm with a passkey of another, and counts that', function (): void {
    $ofBram = new FakePasskey;
    $ofBram->belongsTo($this->bram);

    ($this->expectFailed)($ofBram->answer(($this->question)()), 'unknown_passkey');
    expect(DB::table('passkeys')->where('user_id', $this->bram->id)->value('last_used_at'))->toBeNull();
});

it('does not confirm with a wrong answer, or one to another question', function (Closure $answer, string $reason): void {
    ($this->expectFailed)($answer->call($this), $reason);
})->with([
    'wrong signature' => [fn (): string => $this->passkey->answer(($this->question)(), isTampered: true), 'wrong_passkey'],
    'no answer' => [fn (): string => '{}', 'no_challenge'],
    'for signing in' => [fn (): string => $this->passkey->answer($this->askOutside($this->guest(), StartPasskey::class)->options), 'no_challenge'],
    'for adding' => [fn (): string => $this->passkey->answer($this->ownPasskeyOptions()), 'no_challenge'],
    'of another' => [fn (): string => $this->passkey->answer($this->askOutside($this->bram, StartPasskeyConfirmation::class)->options), 'no_challenge'],
]);

it('does not sign in with the answer for confirming', function (): void {
    $outcome = $this->askOutside($this->guest(), SignInWithPasskey::class, ['answer' => $this->passkey->answer(($this->question)())]);

    expect($outcome->failure)->toBe(SignInOutcome::FAILED);
});

it('takes an answer once, also a wrong one', function (): void {
    $options = ($this->question)();
    ($this->confirm)($this->passkey->answer($options, isTampered: true));

    expect(($this->confirm)($this->passkey->answer($options))->failure)->toBe(SignInOutcome::FAILED);
});

it('ends this sign-in after five failures, and no other', function (): void {
    foreach (range(1, 5) as $ignored) {
        ($this->confirm)('{}');
    }

    expect(DB::table('sign_ins')->whereNotNull('revoked_at')->pluck('id')->map(fn (mixed $number): int => (int) $number)->all())->toBe([$this->current->id])
        ->and(json_decode((string) $this->securityLog()->last()->changes, true))->toBe(['is_revoked' => ['old' => false, 'new' => true]]);
});

it('does not count a try while the IP address waits', function (): void {
    DB::table('sign_in_brakes')->insert(['id' => 'ip:passkey:192.0.2.1', 'failures' => json_encode(array_fill(0, 20, now()->getTimestamp())), 'expires_at' => now()->addHour()]);

    expect(($this->confirm)($this->passkey->answer(($this->question)()))->failure)->toBe(SignInOutcome::TOO_MANY)
        ->and((int) DB::table('sign_ins')->where('id', $this->current->id)->value('confirm_failures'))->toBe(0);
});

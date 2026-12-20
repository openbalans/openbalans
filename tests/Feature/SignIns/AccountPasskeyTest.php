<?php

declare(strict_types=1);

use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Account\AccountRefusal;
use Openbalans\Platform\Actions\Account\AddedPasskey;
use Openbalans\Platform\Actions\Account\AddPasskey;
use Openbalans\Platform\Actions\Account\NamedPasskey;
use Openbalans\Platform\Actions\Account\RemovePasskey;
use Openbalans\Platform\Actions\Account\RenamePasskey;
use Openbalans\Platform\Actions\Account\StartOwnPasskey;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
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
    $this->add = fn (string $options, string $name = 'Work phone'): AddedPasskey => $this->change(AddPasskey::class, ['name' => $name, 'passkey' => $this->passkey->register($options)]);
    $this->signIn = fn (FakePasskey $passkey, string $handle): SignInOutcome => $this->askOutside(
        $this->guest(), SignInWithPasskey::class, ['answer' => $passkey->answer($this->askOutside($this->guest(), StartPasskey::class)->options, handle: $handle)],
    );
    $this->expectRefused = function (Closure $call, string $refusal, array $fields = []): void {
        $before = DB::table('passkeys')->orderBy('id')->get();
        $refused = $this->refusal($call);

        expect([$refused->refusal, $refused->fields])->toBe([$refusal, $fields])->and(DB::table('passkeys')->orderBy('id')->get())->toEqual($before);
        $this->expectSignInsUnchanged();
    };
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $anna = new Requester(RequesterKind::User, (string) $this->anna->id);
    $phone = new FakePasskey()->belongsTo($this->anna);
    $answer = $this->passkey->register($this->ownPasskeyOptions());
    Event::listen(JobProcessing::class, fn () => $this->visit($this->current));
    $done = new SignInOutcome('', null, null);

    SameEverywhere::prove(StartOwnPasskey::class, [], new PasskeyQuestion(''), generated: ['options'], requester: $anna);
    SameEverywhere::prove(AddPasskey::class, ['name' => 'Work phone', 'passkey' => $answer], new AddedPasskey(0, $done), generated: ['passkey', 'signIn'], requester: $anna);
    SameEverywhere::prove(RenamePasskey::class, ['passkey' => $phone->id, 'name' => 'Old phone'], new NamedPasskey($phone->id, 'Old phone'), requester: $anna);
    SameEverywhere::prove(RemovePasskey::class, ['passkey' => $phone->id], $done, generated: ['token'], requester: $anna);
});

it('adds a passkey with a name, which signs in after that', function (): void {
    $added = ($this->add)($this->ownPasskeyOptions());
    $row = DB::table('passkeys')->sole();
    $log = $this->securityLog()->last();

    $this->expectOnlyThisSignIn($added->signIn->token);
    expect([(int) $row->id, (int) $row->user_id, $row->name])->toBe([$added->passkey, $this->anna->id, 'Work phone'])
        ->and([$log->kind, $log->action, $log->subject_type, $log->subject_id, $log->delete_after])->toBe(['access', 'account.add_passkey', 'passkey', (string) $added->passkey, null])
        ->and(($this->signIn)($this->passkey, Base64UrlSafe::decodeNoPadding($this->stored($this->anna)->webauthn_handle))->token)->not->toBeNull();
});

it('knows the person by their own handle, and names the passkeys they have, so a device does not replace one', function (): void {
    $phone = new FakePasskey;
    $phone->belongsTo($this->anna);
    new FakePasskey()->belongsTo($this->bram);
    $options = json_decode($this->ownPasskeyOptions(), true);

    expect($options['user'])->toMatchArray(['id' => $this->stored($this->anna)->webauthn_handle, 'name' => 'anna@example.org', 'displayName' => 'Anna'])
        ->and(array_column($options['excludeCredentials'], 'id'))->toBe([Base64UrlSafe::encodeUnpadded($phone->id)]);
});

it('adds nothing with an answer to another question', function (Closure $options): void {
    ($this->expectRefused)(fn (): mixed => ($this->add)($options->call($this)), Refused::INVALID_INPUT, ['passkey' => 'invalid']);
})->with([
    'for signing in' => [fn (): string => $this->askOutside($this->guest(), StartPasskey::class)->options],
    'for confirming' => [fn (): string => $this->change(StartPasskeyConfirmation::class)->options],
    'too late' => [function (): string {
        $options = $this->ownPasskeyOptions();
        $this->travel(5)->minutes();
        $this->signInFreshly();

        return $options;
    }],
    'of another' => [function (): string {
        $this->visit($this->signedIn($this->bram));
        $options = $this->askOutside($this->bram, StartOwnPasskey::class)->options;
        $this->visit($this->current);

        return $options;
    }],
]);

it('adds a passkey once, and none of another person', function (): void {
    $options = $this->ownPasskeyOptions();
    $this->passkey->belongsTo($this->bram);
    ($this->expectRefused)(fn (): mixed => ($this->add)($options), Refused::INVALID_INPUT, ['passkey' => 'in_use']);
    $this->passkey = new FakePasskey;
    ($this->add)($options);

    expect($this->refusal(fn (): mixed => ($this->add)($options))->fields)->toBe(['passkey' => 'invalid'])->and(DB::table('passkeys')->count())->toBe(2);
});

it('gives no passkey where browsers have none', function (): void {
    config(['app.url' => 'https://192.0.2.10']);

    ($this->expectRefused)(fn (): mixed => $this->ownPasskeyOptions(), StartPasskey::UNAVAILABLE);
});

it('renames an own passkey, which is no other way to sign in', function (): void {
    $own = new FakePasskey()->belongsTo($this->anna);
    $ofBram = new FakePasskey()->belongsTo($this->bram);
    ($this->expectRefused)(fn (): mixed => $this->change(RenamePasskey::class, ['passkey' => $ofBram->id, 'name' => 'Mine']), Refused::NOT_FOUND);

    $this->change(RenamePasskey::class, ['passkey' => $own->id, 'name' => 'Old phone']);
    expect(DB::table('passkeys')->orderBy('id')->pluck('name')->all())->toBe(['Old phone', 'Invented phone'])
        ->and([$this->securityLog()->last()->outcome, $this->securityLog()->last()->changes, substr((string) $this->securityLog()->last()->delete_after, 0, 10)])->toBe(['renamed', null, '2027-12-19']);
    $this->expectSignInsUnchanged();
});

it('removes an own passkey, but never the last method', function (): void {
    $own = new FakePasskey()->belongsTo($this->anna);
    $ofBram = new FakePasskey()->belongsTo($this->bram);
    $remove = fn (int $passkey): mixed => $this->change(RemovePasskey::class, ['passkey' => $passkey]);
    ($this->expectRefused)(fn (): mixed => $remove($ofBram->id), Refused::NOT_FOUND);
    $this->onlyPasskey($this->anna, $this->passkey);

    $this->expectOnlyThisSignIn($remove($own->id)->token);
    $log = $this->securityLog()->last();
    expect(DB::table('passkeys')->where('id', $own->id)->exists())->toBeFalse()
        ->and([$log->subject_type, $log->subject_id, json_decode((string) $log->changes, true), $log->delete_after])->toBe(['passkey', (string) $own->id, ['exists' => ['old' => true, 'new' => false]], null])
        ->and($this->refusal(fn (): mixed => $remove((int) DB::table('passkeys')->where('user_id', $this->anna->id)->value('id')))->refusal)->toBe(AccountRefusal::LAST_METHOD)
        ->and(DB::table('passkeys')->where('user_id', $this->anna->id)->count())->toBe(1);
});

<?php

declare(strict_types=1);

use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Members\ChangeRole;
use Openbalans\Platform\Actions\Probes\AccountProbe;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\SignIns\ConfirmSignIn;
use Openbalans\Platform\Actions\SignIns\EndedSignIn;
use Openbalans\Platform\Actions\SignIns\ListSignIns;
use Openbalans\Platform\Actions\SignIns\RevokeSignIn;
use Openbalans\Platform\Actions\SignIns\SignInList;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\SignIns\SignInSummary;
use Openbalans\Platform\Actions\SignIns\SignOut;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\SignIns\Visitor;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Actions\ReadNote;
use Tests\Support\SignIns\HasSignIns;

pest()->use(HasSignIns::class);

beforeEach(function (): void {
    $this->setUpSignIns();
    $this->confirm = fn (string $password = self::PASSWORD, ?string $code = null): SignInOutcome => $this->askOutside($this->anna, ConfirmSignIn::class, ['password' => $password, 'code' => $code ?? $this->code()]);
    $this->list = fn (): array => $this->askOutside($this->anna, ListSignIns::class)->signIns;
    $this->changeRole = fn (): mixed => $this->ask($this->anna, ChangeRole::class, ['user' => $this->cas->id, 'role' => 'viewer']);
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $signIn = $this->signedIn($this->anna);
    $anna = new Requester(RequesterKind::User, (string) $this->anna->id);

    // A job has no visitor, so it gets one here to compare the rest.
    Event::listen(JobProcessing::class, fn () => $this->visit($signIn));

    SameEverywhere::prove(ConfirmSignIn::class, ['password' => self::PASSWORD, 'code' => $this->code()], new SignInOutcome('', null, null), generated: ['token'], requester: $anna);
    SameEverywhere::prove(ListSignIns::class, [], new SignInList([
        new SignInSummary($signIn->id, true, 'password', '192.0.2.1', 'Invented browser', '2026-12-19T12:00:00Z', '2026-12-19T12:00:00Z'),
    ]), requester: $anna);
    SameEverywhere::prove(RevokeSignIn::class, ['signIn' => $signIn->id], new EndedSignIn($signIn->id), requester: $anna);
    SameEverywhere::prove(SignOut::class, [], new EndedSignIn($signIn->id), requester: $anna);
});

it('is fresh for five minutes after signing in or confirming, in that sign-in only (example 28)', function (): void {
    $this->signedIn($this->anna);
    $this->travel(5 * 60 - 1)->seconds();
    ($this->changeRole)();
    $this->travel(2)->seconds();
    expect($this->refusal($this->changeRole)->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN);

    $first = app(Visitor::class)->signIn();
    ($this->confirm)();
    ($this->changeRole)();

    $other = $this->signedIn($this->anna);
    DB::table('sign_ins')->where('id', $other->id)->update(['confirmed_at' => '2026-12-19 11:00:00']);
    expect($other->id)->not->toBe($first)->and($this->refusal($this->changeRole)->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN);
});

it('is not fresh with the sign-in of another, one that ended, or none', function (Closure $arrange): void {
    $arrange->call($this);

    expect($this->refusal($this->changeRole)->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN);
})->with([
    'another' => [fn () => $this->signedIn($this->bram)],
    'revoked' => [fn () => DB::table('sign_ins')->where('id', $this->signedIn($this->anna)->id)->update(['revoked_at' => now()])],
    'none' => [fn (): null => null],
]);

it('gives the sign-in a new token when it is confirmed', function (): void {
    $signIn = $this->signedIn($this->anna);
    $this->travel(1)->minutes();
    $outcome = ($this->confirm)();
    $row = DB::table('sign_ins')->sole();
    $log = $this->securityLog()->sole();

    expect($row->token_hash)->toBe(hash('sha256', (string) $outcome->token))->not->toBe($signIn->token_hash)
        ->and(substr((string) $row->confirmed_at, 0, 19))->toBe('2026-12-19 12:01:00')->and(substr((string) $row->expires_at, 0, 19))->toBe('2026-12-20 00:00:00')
        ->and([$log->kind, $log->action, $log->outcome, $log->subject_type, $log->subject_id])->toBe(['sign_in', 'sign_in.confirm', 'accepted', 'sign_in', (string) $signIn->id]);
});

it('confirms nothing with a wrong password or code, and counts it for this sign-in', function (string $password, ?string $code, string $reason, int $codeFailures): void {
    $signIn = $this->signedIn($this->anna);
    $outcome = ($this->confirm)($password, $code);

    expect($outcome)->toEqual(new SignInOutcome(null, SignInOutcome::FAILED, null))
        ->and(DB::table('sign_ins')->sole()->token_hash)->toBe($signIn->token_hash)
        ->and($this->securityLog()->sole()->outcome)->toBe($reason)->and([(int) $this->stored($this->anna)->password_failures, (int) $this->stored($this->anna)->code_failures, (int) DB::table('sign_ins')->sole()->confirm_failures])->toBe([0, $codeFailures, 1])
        ->and(json_decode((string) DB::table('sign_in_brakes')->where('id', 'like', 'ip:%')->sole()->failures, true))->toHaveCount(1);
})->with([['wrong', null, 'wrong_password', 0], ['invented horse staple', '000000', 'wrong_code', 1]]);

it('ends the sign-in after five failed confirmations, and no other', function (): void {
    $other = $this->signedIn($this->anna);
    $signIn = $this->signedIn($this->anna);

    foreach (range(1, 4) as $ignored) {
        ($this->confirm)('wrong');
    }

    expect(DB::table('sign_ins')->whereNotNull('revoked_at')->count())->toBe(0)->and(($this->confirm)('wrong')->failure)->toBe(SignInOutcome::FAILED)
        ->and(DB::table('sign_ins')->whereNotNull('revoked_at')->pluck('id')->map(intval(...))->all())->toBe([$signIn->id])
        ->and($this->securityLog()->pluck('changes')->filter()->map(fn (string $changes): array => json_decode($changes, true))->values()->all())->toBe([['is_revoked' => ['old' => false, 'new' => true]]])
        ->and($this->refusal(fn (): mixed => ($this->confirm)())->refusal)->toBe(Refused::NOT_FOUND);

    $this->visit($other);
    expect(($this->confirm)()->token)->not->toBeNull();
});

it('starts counting failed confirmations again after a right one', function (): void {
    $this->signedIn($this->anna);
    ($this->confirm)('wrong');
    ($this->confirm)();

    expect((int) DB::table('sign_ins')->sole()->confirm_failures)->toBe(0);
});

it('lets a person confirm while a stranger makes signing in wait, without ending that wait', function (): void {
    $this->visit(ip: '192.0.2.66');

    foreach (range(1, 5) as $ignored) {
        $this->tryToSignIn('wrong');
    }

    $this->visit();
    $this->signedIn($this->anna);

    expect(($this->confirm)()->token)->not->toBeNull()
        ->and((int) $this->stored($this->anna)->password_failures)->toBe(5)->and($this->stored($this->anna)->password_wait_until)->not->toBeNull();
});

it('needs a sign-in of this person to confirm or sign out', function (string $action): void {
    $this->signedIn($this->bram);
    $input = $action === ConfirmSignIn::class ? ['password' => self::PASSWORD, 'code' => $this->code()] : [];

    expect($this->refusal(fn () => $this->askOutside($this->anna, $action, $input))->refusal)->toBe(Refused::NOT_FOUND)
        ->and(DB::table('sign_ins')->value('revoked_at'))->toBeNull();
})->with([ConfirmSignIn::class, SignOut::class]);

it('lists the sign-ins of this person that still work, newest first', function (): void {
    $old = $this->signedIn($this->anna);
    $this->signedIn($this->bram);
    $ended = $this->signedIn($this->anna);
    DB::table('sign_ins')->where('id', $ended->id)->update(['revoked_at' => now()]);
    $this->travel(59)->minutes();
    $this->visit(ip: '192.0.2.9');
    $new = $this->signedIn($this->anna);

    expect(array_map(fn (SignInSummary $signIn): array => [$signIn->signIn, $signIn->isCurrent], ($this->list)()))->toBe([[$new->id, true], [$old->id, false]]);
    $this->travel(1)->minutes();
    expect(array_column(($this->list)(), 'signIn'))->toBe([$new->id]);
});

it('revokes another sign-in of this person only, and only when fresh', function (): void {
    $other = $this->signedIn($this->anna);
    $ofBram = $this->signedIn($this->bram);
    $this->signedIn($this->anna);
    $revoke = fn (SignIn $signIn): mixed => $this->askOutside($this->anna, RevokeSignIn::class, ['signIn' => $signIn->id]);

    expect($this->refusal(fn (): mixed => $revoke($ofBram))->refusal)->toBe(Refused::NOT_FOUND)->and($revoke($other))->toEqual(new EndedSignIn($other->id))
        ->and($this->refusal(fn (): mixed => $revoke($other))->refusal)->toBe(Refused::NOT_FOUND)
        ->and(DB::table('sign_ins')->whereNotNull('revoked_at')->pluck('id')->map(intval(...))->all())->toBe([$other->id]);

    $this->travel(6)->minutes();
    expect($this->refusal(fn (): mixed => $revoke($ofBram))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN);
});

it('signs out this sign-in only', function (): void {
    $other = $this->signedIn($this->anna);
    $this->signedIn($this->anna);
    $this->askOutside($this->anna, SignOut::class);

    expect(array_column(($this->list)(), 'signIn'))->toBe([$other->id])
        ->and(json_decode((string) $this->securityLog()->first()->changes, true))->toBe(['is_revoked' => ['old' => false, 'new' => true]]);
});

it('refuses everything to a blocked person, inside an administration too (SEC-5)', function (): void {
    $this->probe(fn (Changes $changes): Changes => $changes->of('installation', 1));
    $this->anna->forceFill(['blocked_at' => now()])->save();

    expect($this->refusal(fn () => $this->askOutside($this->anna, AccountProbe::class, ['id' => 1]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->ask($this->anna, ReadNote::class, ['id' => $this->noteOfA->id]))->refusal)->toBe(Refused::FORBIDDEN);
});

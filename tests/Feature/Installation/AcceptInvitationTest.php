<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Invitations\AcceptAsNew;
use Openbalans\Platform\Actions\Invitations\AcceptedAsNew;
use Openbalans\Platform\Actions\Invitations\AcceptedInvitation;
use Openbalans\Platform\Actions\Invitations\AcceptInvitation;
use Openbalans\Platform\Actions\Invitations\InvitationDetails;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Invitations\OpenedInvitation;
use Openbalans\Platform\Actions\Invitations\OpenInvitation;
use Openbalans\Platform\Actions\Members\MemberRefusal;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Members\WithdrawInvitation;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Invitations\InvitationPurpose;
use Openbalans\Platform\Models\User;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\SignIns\AcceptsInvitations;
use Tests\Support\SignIns\FakePasskey;

pest()->use(AcceptsInvitations::class);

beforeEach(function (): void {
    $this->setUpInvitations();
    $this->open = fn (string $token, User|Requester|null $who = null): OpenedInvitation => $this->askOutside($who ?? $this->guest(), OpenInvitation::class, ['token' => $token]);
    $this->join = function (User $who, string $token): AcceptedInvitation {
        $this->signedIn($who);

        return $this->askOutside($who, AcceptInvitation::class, ['token' => $token]);
    };
    // What somebody can do now: installation rights, and roles by administration.
    $this->given = fn (User $user): array => [
        DB::table('installation_rights')->where('user_id', $user->id)->orderBy('right')->pluck('right')->all(),
        DB::table('memberships')->where('user_id', $user->id)->orderBy('administration_id')->pluck('role', 'administration_id')->all(),
    ];
    $this->frits = fn (): User => User::query()->where('email', self::FRITS)->sole();
    $this->log = fn (): stdClass => $this->securityLog()->last();
});

$invalid = new LinkFailure(LinkFailure::INVALID_LINK, null, []);

it('behaves the same through every entry point (ARC-2)', function () use ($invalid): void {
    $token = $this->link();
    $input = $this->withApp($token);
    $forBram = $this->link(email: 'bram@example.org', purpose: 'first_owner');
    $bram = new Requester(RequesterKind::User, (string) $this->bram->id);

    // A job has no visitor, so it gets one here to compare the rest.
    $signIn = null;
    Event::listen(JobProcessing::class, function () use (&$signIn): void {
        $this->visit($signIn);
    });
    $opened = ($this->open)($token);
    DB::table('invitations')->update(['opened_at' => null]);
    SameEverywhere::prove(OpenInvitation::class, ['token' => $token], $opened);
    SameEverywhere::prove(AcceptAsNew::class, $input, new AcceptedAsNew(0, new SignInOutcome(null, null, null), [], $this->a->id, null), generated: ['user', 'signIn', 'recoveryCodes']);
    SameEverywhere::prove(AcceptAsNew::class, [...$input, 'token' => 'made up'], new AcceptedAsNew(null, null, [], null, $invalid));
    $signIn = $this->signedIn($this->bram);
    SameEverywhere::prove(AcceptInvitation::class, ['token' => $forBram], new AcceptedInvitation((int) DB::table('administrations')->max('id'), null), requester: $bram);
});

it('shows what a link gives, as often as somebody opens it', function (string $purpose, Closure $details): void {
    $token = $this->link($purpose);
    $expected = $details->call($this);

    expect(($this->open)($token))->toEqual(new OpenedInvitation($expected, null))
        ->and(($this->open)($token, $this->bram)->invitation)->toEqual($expected)
        ->and(DB::table('invitations')->value('used_at'))->toBeNull()
        ->and([($this->log)()->subject_type, ($this->log)()->outcome, substr((string) ($this->log)()->delete_after, 0, 10)])->toBe(['invitation', 'opened', '2027-12-19']);
})->with([
    'member' => ['member', fn (): InvitationDetails => new InvitationDetails(InvitationPurpose::Member, self::FRITS, 'Anna', 'Bakkerij A', Role::Bookkeeper, false, false, false)],
    'first owner' => ['first_owner', fn (): InvitationDetails => new InvitationDetails(InvitationPurpose::FirstOwner, self::FRITS, 'Eva', 'Cafe C', Role::Owner, false, false, false)],
    'user' => ['user', fn (): InvitationDetails => new InvitationDetails(InvitationPurpose::User, self::FRITS, 'Eva', null, null, true, false, false)],
    'install' => ['install', fn (): InvitationDetails => new InvitationDetails(InvitationPurpose::Install, null, null, null, null, true, true, false)],
]);

it('tells whether the invited address has an account already', function (): void {
    expect(($this->open)($this->link(email: 'bram@example.org', purpose: 'user'))->invitation->hasAccount)->toBeTrue();
});

it('makes an account with a password and an app, and signs in', function (): void {
    $input = $this->withApp($this->link());
    $outcome = $this->accept($input);
    $user = ($this->frits)();
    $signIn = DB::table('sign_ins')->sole();
    $log = ($this->log)();

    expect($outcome->failure)->toBeNull()->and($outcome->administration)->toBe($this->a->id)
        ->and([$outcome->signIn->failure, hash('sha256', (string) $outcome->signIn->token)])->toBe([null, $signIn->token_hash])
        ->and([(int) $signIn->user_id, $signIn->method])->toBe([$user->id, 'password'])
        ->and($outcome->recoveryCodes)->toHaveCount(10)
        ->and($user->name)->toBe('Frits')->and($this->stored($user)->password)->toStartWith('$argon2id$')
        ->and(DB::table('invitations')->value('used_at'))->not->toBeNull()
        ->and([$log->kind, $log->action, $log->requester, $log->subject_type, $log->subject_id, $log->result, $log->outcome, $log->delete_after])
        ->toBe(['access', 'invitations.accept_as_new', 'guest:guest', 'user', (string) $user->id, 'succeeded', null, null])
        ->and(json_decode((string) $log->changes, true))->toBe([
            'invitation' => ['old' => null, 'new' => (int) DB::table('invitations')->value('id')], 'method' => ['old' => null, 'new' => 'password'],
            'administration' => ['old' => null, 'new' => $this->a->id], 'role' => ['old' => null, 'new' => 'bookkeeper'],
        ]);

    // The code of accepting does not work again (example 24).
    $code = fn (): string => $this->code(secret: $user->fresh()->appSecret());
    expect($this->tryToSignIn(code: $code(), email: self::FRITS)->token)->toBeNull();
    $this->travel(30)->seconds();
    expect($this->tryToSignIn(code: $code(), email: self::FRITS)->token)->not->toBeNull();
});

it('gives exactly what the link is for, and nothing else in the same row (SEC-5)', function (string $purpose, Closure $expected): void {
    $token = $this->link($purpose);
    // Everything that such a row must not give.
    $more = in_array($purpose, ['member', 'first_owner'], true)
        ? ['installation_rights' => json_encode(array_column(InstallationRight::cases(), 'value'))]
        : ['administration_id' => $this->a->id, 'role' => 'owner'];
    DB::table('invitations')->update($more);
    $shown = ($this->open)($token)->invitation;
    $isJoining = in_array($purpose, ['member', 'first_owner'], true);
    expect([$shown->administration !== null, $shown->role !== null, $shown->createAdministrations])->toBe([$isJoining, $isJoining, ! $isJoining]);

    $this->accept($this->withPasskey($token));

    expect(($this->given)(($this->frits)()))->toBe($expected->call($this));
})->with([
    'member' => ['member', fn (): array => [[], [$this->a->id => 'bookkeeper']]],
    'first owner' => ['first_owner', fn (): array => [[], [(int) DB::table('administrations')->max('id') => 'owner']]],
    'user' => ['user', fn (): array => [['create_administrations'], []]],
    'install' => ['install', fn (): array => [['create_administrations', 'manage_installation'], []]],
]);

it('gives the same to somebody who has an account and is signed in', function (string $purpose, Closure $expected): void {
    $token = $this->link($purpose, 'bram@example.org');
    DB::table('memberships')->where('user_id', $this->bram->id)->delete();
    $outcome = ($this->join)($this->bram, $token);

    expect($outcome->failure)->toBeNull()->and(($this->given)($this->bram))->toBe($expected->call($this))
        ->and($outcome->administration)->toBe(array_key_first(($this->given)($this->bram)[1]))
        ->and(DB::table('users')->count())->toBe(5)->and(DB::table('sign_ins')->count())->toBe(1)
        ->and([($this->log)()->subject_type, ($this->log)()->subject_id])->toBe(['user', (string) $this->bram->id])
        ->and(($this->join)($this->bram, $token)->failure->code)->toBe(LinkFailure::INVALID_LINK);
})->with([
    'member' => ['member', fn (): array => [[], [$this->a->id => 'bookkeeper']]],
    'first owner' => ['first_owner', fn (): array => [[], [(int) DB::table('administrations')->max('id') => 'owner']]],
    'user' => ['user', fn (): array => [['create_administrations'], []]],
    'install' => ['install', fn (): array => [['create_administrations', 'manage_installation'], []]],
]);

it('says who gave a right, and leaves a right alone that somebody has already', function (): void {
    $this->give($this->bram, InstallationRight::CreateAdministrations);
    ($this->join)($this->bram, $this->link('user', 'bram@example.org'));
    $this->accept($this->withPasskey($this->link('user')));

    expect(DB::table('installation_rights')->where('user_id', ($this->frits)()->id)->value('granted_by'))->toEqual($this->eva->id)
        ->and(($this->given)($this->bram)[0])->toBe(['create_administrations']);
});

it('never changes a membership that exists, suspended or not', function (): void {
    DB::table('memberships')->where('user_id', $this->bram->id)->update(['suspended_at' => now(), 'role' => 'viewer']);
    $token = $this->link(email: 'bram@example.org');

    expect($this->refusal(fn () => ($this->join)($this->bram, $token))->refusal)->toBe(MemberRefusal::ALREADY_MEMBER)
        ->and(DB::table('memberships')->where('user_id', $this->bram->id)->whereNotNull('suspended_at')->value('role'))->toBe('viewer')
        ->and(DB::table('invitations')->value('used_at'))->toBeNull();
});

it('gives one answer for every link that does not work, and leaves nothing behind (example 10)', function (Closure $arrange, string $reason = 'invalid_link') use ($invalid): void {
    $token = $this->link();
    $input = [...$this->withApp($token), ...$arrange->call($this, $token) ?? []];
    $before = [DB::table('users')->count(), DB::table('memberships')->count(), DB::table('invitations')->get()->toArray()];

    expect($this->accept($input))->toEqual(new AcceptedAsNew(null, null, [], null, $invalid))
        ->and([DB::table('users')->count(), DB::table('memberships')->count(), DB::table('invitations')->get()->toArray()])->toEqual($before)
        ->and(DB::table('sign_ins')->count() + DB::table('recovery_codes')->count())->toBe(0)
        ->and([($this->log)()->result, ($this->log)()->outcome, substr((string) ($this->log)()->delete_after, 0, 10)])->toBe(['succeeded', $reason, now()->addYear()->toDateString()])
        ->and(json_decode((string) DB::table('sign_in_brakes')->where('id', 'ip:link:192.0.2.1')->value('failures'), true))->toHaveCount(1);
})->with([
    'unknown' => [fn (): array => ['token' => str_repeat('a', 64)]],
    'expired' => [function (): void {
        $this->travel(7)->days();
    }],
    'used' => [function (): void {
        DB::table('invitations')->update(['used_at' => now()]);
    }],
    'withdrawn' => [function (): void {
        $this->ask($this->anna, WithdrawInvitation::class, ['invitation' => (int) DB::table('invitations')->value('id')]);
    }],
    'the inviter is no owner any more (example 16)' => [function (): void {
        DB::table('memberships')->where('user_id', $this->anna->id)->update(['role' => 'viewer']);
    }],
    'for another address' => [fn (): array => ['email' => 'greet@example.org'], 'wrong_address'],
]);

it('gives that answer when opening and accepting with an account too', function () use ($invalid): void {
    $token = $this->link();

    expect(($this->open)('made up'))->toEqual(new OpenedInvitation(null, $invalid))
        ->and(($this->join)($this->bram, $token))->toEqual(new AcceptedInvitation(null, $invalid))
        ->and(DB::table('invitations')->value('used_at'))->toBeNull()
        ->and([($this->log)()->requester, ($this->log)()->subject_type])->toBe(["user:{$this->bram->id}", 'invitation']);
});

it('asks somebody with an account to sign in first, and does not use the link up', function (string $purpose, int $failures): void {
    $token = $this->link($purpose, 'bram@example.org');
    $users = DB::table('users')->count();
    $failure = $this->accept(['token' => $token, 'name' => 'Bram', 'email' => ' BRAM@example.org', 'password' => self::PASSWORD, 'appSecret' => 'x', 'code' => 'x'])->failure;
    $brake = DB::table('sign_in_brakes')->where('id', 'ip:link:192.0.2.1')->value('failures');

    expect($failure)->toEqual(new LinkFailure(LinkFailure::SIGN_IN_FIRST, null, []))->and(DB::table('invitations')->whereNotNull('used_at')->count())->toBe(0)
        ->and(DB::table('users')->count())->toBe($users)->and(count(json_decode((string) $brake, true) ?? []))->toBe($failures)
        ->and($this->securityLog()->where('outcome', 'taken_address')->count())->toBe($failures);
    // The link of the first administrator names no address, so somebody could try any with it.
})->with(['member' => ['member', 0], 'first owner' => ['first_owner', 0], 'user' => ['user', 0], 'install' => ['install', 1]]);

it('remembers who invited the account, because nobody checked the address', function (string $purpose, ?string $inviter): void {
    $this->accept($this->withPasskey($this->link($purpose)));

    expect(($this->frits)()->invited_by)->toBe($inviter === null ? null : $this->{$inviter}->id);
})->with(['member' => ['member', 'anna'], 'first owner' => ['first_owner', 'eva'], 'user' => ['user', 'eva'], 'install' => ['install', null]]);

it('makes the recovery codes before the sign-in, as the lock order says (ADR-0010)', function (): void {
    $input = $this->withPasskey($this->link());
    $tables = [];
    DB::listen(function (QueryExecuted $query) use (&$tables): void {
        if (preg_match('/^insert into .(recovery_codes|sign_ins)\b/', $query->sql, $match) === 1) {
            $tables[] = $match[1];
        }
    });
    $this->accept($input);

    expect(array_values(array_unique($tables)))->toBe(['recovery_codes', 'sign_ins']);
});

it('logs only the first time that a link is opened, whoever opens it', function (): void {
    $token = $this->link();
    ($this->open)($token);
    ($this->open)($token);
    $this->visit(ip: '192.0.2.2');

    expect(($this->open)($token)->invitation)->not->toBeNull()->and(($this->open)($token, $this->bram)->invitation)->not->toBeNull()
        ->and($this->securityLog()->where('action', 'invitations.open')->pluck('ip')->all())->toBe(['192.0.2.1'])
        ->and(substr((string) DB::table('invitations')->value('opened_at'), 0, 19))->toBe('2026-12-19 12:00:00');
});

it('stops an IP address after ten failures in an hour, shared by opening and accepting', function (): void {
    $token = $this->link();
    $input = $this->withApp($token);

    foreach (range(1, 5) as $ignored) {
        ($this->open)('made up');
        $this->accept([...$input, 'token' => 'made up']);
    }

    $tooMany = new LinkFailure(LinkFailure::TOO_MANY, 3600, []);
    expect(($this->open)($token)->failure)->toEqual($tooMany)->and($this->accept($input)->failure)->toEqual($tooMany)
        ->and(($this->join)($this->bram, $token)->failure)->toEqual($tooMany)
        ->and($this->securityLog()->pluck('outcome')->countBy()->all())->toMatchArray(['invalid_link' => 10, 'ip_waits' => 1])
        ->and($this->tryToSignIn()->token)->not->toBeNull();

    $this->travel(1)->hours();
    expect(($this->open)($token)->failure)->toBeNull();
});

it('lets a guest accept on the screen only, and a signed-in person only with the own account', function (): void {
    $token = $this->link();
    $input = $this->withApp($token);

    expect($this->refusal(fn () => $this->askOutside($this->bram, AcceptAsNew::class, $input))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->askOutside($this->guest(), AcceptInvitation::class, ['token' => $token]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->askOutside($this->guest(), AcceptAsNew::class, $input, EntryPoint::Api))->refusal)->toBe(Refused::FORBIDDEN);
});

it('stores no link, sign-in or recovery code that a stolen database gives away (example 19)', function (): void {
    $token = $this->link();
    $outcome = $this->accept($this->withPasskey($token, passkey: new FakePasskey));
    $tables = json_encode(array_map(fn (string $table): array => DB::table($table)->get()->all(), ['invitations', 'sign_ins', 'recovery_codes', 'users', 'passkeys', 'passkey_challenges', 'security_log']));

    foreach ([$token, $outcome->signIn->token, ...$outcome->recoveryCodes, ...str_replace('-', '', $outcome->recoveryCodes)] as $secret) {
        expect(str_contains((string) $tables, (string) $secret))->toBeFalse();
    }
});

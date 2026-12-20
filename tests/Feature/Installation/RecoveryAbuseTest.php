<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Administrations\AssignOwner;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Invitations\AcceptInvitation;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Members\ListMembers;
use Openbalans\Platform\Actions\Members\ResumeMember;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Users\CreateRecoveryLink;
use Openbalans\Platform\Actions\Users\OpenRecovery;
use Openbalans\Platform\Actions\Users\ProofKind;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\RecoveryCodes;
use Tests\Support\SignIns\RecoversAccounts;

pest()->use(RecoversAccounts::class);

beforeEach(function (): void {
    $this->setUpInvitations();
    $this->proofs = fn (string $token): array => $this->askOutside($this->guest(), OpenRecovery::class, ['token' => $token])->recovery->proofs;

    // Does something right before the first query that matches, as another process could while this one waits.
    $this->before = function (string $pattern, Closure $work): void {
        DB::connection()->beforeExecuting(function (string $query) use ($pattern, &$work): void {
            if ($work instanceof Closure && preg_match($pattern, $query) === 1) {
                [$now, $work] = [$work, null];
                $now();
            }
        });
    };
});

const INSTALLATION = '/from [`"\[]installation[`"\]]/';

it('takes ten wrong proofs for a person, over every link and IP address (SEC-1)', function (): void {
    $codes = app(RecoveryCodes::class)->renew($this->anna->id);

    foreach ([4, 4, 2] as $number => $tries) {
        $this->visit(ip: "192.0.2.{$number}");
        $token = $this->recoveryLink($this->anna);
        $method = $this->newAppFor($token);
        expect(($this->proofs)($token))->toBe([ProofKind::Password, ProofKind::RecoveryCode]);

        for ($try = 0; $try < $tries; $try++) {
            expect($this->recover($token, [...$method, 'proofKind' => 'password', 'proof' => 'wrong'])->failure?->fields)->toBe(['proof' => 'invalid']);
        }

        // Anna signing in as always does not give the guesser a new start.
        $this->travel(2)->minutes();
        expect($this->tryToSignIn()->token)->not->toBeNull();
    }

    foreach (['the same link', 'a new link'] as $link) {
        $token = $link === 'a new link' ? $this->recoveryLink($this->anna) : $token;
        $method = $this->newAppFor($token);
        expect(($this->proofs)($token))->toBe([])
            ->and($this->recover($token, [...$method, 'proofKind' => 'password', 'proof' => self::PASSWORD])->failure)->toEqual(new LinkFailure(LinkFailure::INVALID_INPUT, null, ['proof' => 'unavailable']))
            ->and($this->recover($token, [...$method, 'proofKind' => 'recovery_code', 'proof' => $codes[0]])->failure?->fields)->toBe(['proof' => 'unavailable']);
    }

    expect($this->recover($token, [...$method, 'withoutProof' => true])->failure)->toBeNull()
        ->and(($this->proofs)($this->recoveryLink($this->anna)))->toBe([ProofKind::Password, ProofKind::RecoveryCode]);
});

it('takes no code of the old app for a proof', function (): void {
    $token = $this->recoveryLink($this->anna);
    $refused = $this->refusal(fn () => $this->recover($token, [...$this->newAppFor($token), 'proofKind' => 'app_code', 'proof' => $this->code()]));

    expect($refused->refusal)->toBe(Refused::INVALID_INPUT)->and(array_keys($refused->fields))->toBe(['proofKind']);
});

it('accepts nothing with a sign-in that ended, also while waiting', function (string $purpose, bool $isWaiting): void {
    $frits = $this->person('Frits');
    $token = $this->link($purpose);
    $signIn = $this->signedIn($frits);
    $end = fn (): int => DB::table('sign_ins')->where('id', $signIn->id)->update(['revoked_at' => now()]);
    $isWaiting ? ($this->before)(INSTALLATION, $end) : $end();

    expect($this->refusal(fn () => $this->askOutside($frits, AcceptInvitation::class, ['token' => $token]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and(DB::table('memberships')->where('user_id', $frits->id)->count())->toBe(0)
        ->and(DB::table('installation_rights')->where('user_id', $frits->id)->count())->toBe(0)
        ->and(DB::table('invitations')->whereNotNull('used_at')->count())->toBe(0);
})->with(['member', 'first_owner', 'user'])->with(['while waiting' => [true], 'before' => [false]]);

it('refuses an administrator who is blocked while waiting (SEC-5)', function (): void {
    ($this->before)(INSTALLATION, fn (): int => DB::table('users')->where('id', $this->eva->id)->update(['blocked_at' => now()]));

    expect($this->refusal(fn () => $this->askOutside($this->eva, CreateRecoveryLink::class, ['user' => $this->anna->id]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and(DB::table('invitations')->count())->toBe(0);
});

it('suspends exactly the places that the log names', function (): void {
    $token = $this->recoveryLink($this->anna);
    $method = $this->newAppFor($token);
    ($this->before)('/^update [`"\[]memberships/', function (): void {
        $row = (array) DB::table('memberships')->where('user_id', $this->anna->id)->sole();
        unset($row['id']);
        DB::table('memberships')->insert([...$row, 'administration_id' => $this->b->id]);
    });

    expect($this->recover($token, [...$method, 'withoutProof' => true])->suspendedMemberships)->toBe(1)
        ->and(json_decode((string) $this->securityLog()->last()->changes, true)['suspended_in']['new'])->toBe((string) $this->a->id)
        ->and(DB::table('memberships')->where('user_id', $this->anna->id)->whereNotNull('suspended_at')->pluck('administration_id')->map(fn (mixed $number): int => (int) $number)->all())->toBe([$this->a->id]);
});

it('tells who was suspended by a recovery without proof, until somebody lets them in again', function (): void {
    $this->enroll($this->a, $this->eva, Role::Owner);
    DB::table('memberships')->where('user_id', $this->cas->id)->update(['suspended_at' => now()]);
    $reasons = fn (): array => collect($this->ask($this->eva, ListMembers::class, [])->members)->filter(fn (object $member): bool => $member->isSuspended)
        ->mapWithKeys(fn (object $member): array => [$member->name => $member->isSuspendedByRecovery])->all();
    $recover = function (User $user): void {
        $token = $this->recoveryLink($user);
        $this->recover($token, [...$this->newAppFor($token), 'withoutProof' => true]);
    };
    $recover($this->anna);
    expect($reasons())->toBe(['Anna' => true, 'Cas' => false]);

    expect($this->ask($this->eva, ResumeMember::class, ['user' => $this->anna->id])->isSuspendedByRecovery)->toBeFalse()->and($reasons())->toBe(['Cas' => false]);
    $recover($this->anna);
    $this->askOutside($this->command(), AssignOwner::class, ['administration' => $this->a->id, 'email' => 'anna@example.org', 'user' => $this->anna->id], EntryPoint::Command, 'Invented');
    expect((bool) DB::table('memberships')->where('user_id', $this->anna->id)->value('suspended_by_recovery'))->toBeFalse();
});

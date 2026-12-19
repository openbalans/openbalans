<?php

declare(strict_types=1);

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Members\ChangeRole;
use Openbalans\Platform\Actions\Members\ListMembers;
use Openbalans\Platform\Actions\Members\RemoveMember;
use Openbalans\Platform\Actions\Members\ResumeMember;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Administrations\NoCurrentAdministration;
use Openbalans\Platform\Members\Access;
use Openbalans\Platform\Models\Membership;
use Tests\Support\Members\HasMembers;

pest()->use(HasMembers::class);

// Eva owns B, where Bram is a viewer. In A he is a bookkeeper.
beforeEach(function (): void {
    $this->setUpMembers();
    $this->signInFreshly();
    $this->eva = $this->person('Eva');
    $this->enroll($this->b, $this->eva, Role::Owner);
    $this->enroll($this->b, $this->bram, Role::Viewer);
    $this->rowsOfB = fn (): array => DB::table('memberships')->where('administration_id', $this->b->id)->orderBy('id')->get()->map(fn (stdClass $row): array => (array) $row)->all();
});

it('lists the members of its own administration only (DATA-1)', function (): void {
    expect(array_column($this->ask($this->anna, ListMembers::class)->members, 'name'))->toBe(['Anna', 'Bram', 'Cas', 'Dina'])
        ->and(array_map(fn ($member): array => [$member->name, $member->role], $this->ask($this->bram, ListMembers::class, administration: $this->b->id)->members))
        ->toBe([['Eva', Role::Owner], ['Bram', Role::Viewer]]);
});

it('answers the same for a member of another administration and somebody who does not exist (DATA-1)', function (string $action, array $input): void {
    $before = ($this->rowsOfB)();
    $answer = fn (int $user): array => (fn (Refused $refused): array => [$refused->refusal, $refused->fields, $refused->getMessage(), $refused->getPrevious()])(
        $this->refusal(fn () => $this->ask($this->anna, $action, ['user' => $user, ...$input])),
    );

    expect($answer($this->eva->id))->toBe($answer(999_999))
        ->and($answer($this->eva->id)[0])->toBe(Refused::NOT_FOUND)
        ->and(($this->rowsOfB)())->toBe($before);
})->with([
    'role' => [ChangeRole::class, ['role' => 'viewer']],
    'remove' => [RemoveMember::class, []],
    'resume' => [ResumeMember::class, []],
]);

it('leaves the membership of the same user elsewhere alone (DATA-1)', function (string $action, array $input): void {
    DB::table('memberships')->where('user_id', $this->bram->id)->update(['suspended_at' => '2026-12-19 12:00:00']);
    $before = ($this->rowsOfB)();

    $this->ask($this->anna, $action, ['user' => $this->bram->id, ...$input]);

    expect(($this->rowsOfB)())->toBe($before);
})->with([
    'role' => [ChangeRole::class, ['role' => 'owner']],
    'remove' => [RemoveMember::class, []],
    'resume' => [ResumeMember::class, []],
]);

it('reads no membership without an administration (DATA-1)', function (): void {
    Membership::query()->get();
})->throws(NoCurrentAdministration::class);

it('has one membership per user and administration', function (): void {
    $this->enroll($this->a, $this->bram, Role::Viewer);
})->throws(UniqueConstraintViolationException::class);

it('tells which administrations a user has now, as plain values (DATA-1)', function (): void {
    $access = app(Access::class);

    expect($access->of($this->bram->id))->toBe([$this->a->id => Role::Bookkeeper, $this->b->id => Role::Viewer])
        ->and($access->of($this->anna->id))->toBe([$this->a->id => Role::Owner])
        ->and($access->of(999_999))->toBe([]);
});

it('gives the same access inside an administration, and none that ended or is suspended', function (): void {
    $this->travelTo('2026-12-20 12:00:00 UTC');
    $of = DB::table('memberships')->where('user_id', $this->bram->id);
    (clone $of)->where('administration_id', $this->a->id)->update(['suspended_at' => '2026-12-19 12:00:00']);
    $access = fn (): array => $this->in($this->a, fn (): array => app(Access::class)->of($this->bram->id));

    expect($access())->toBe([$this->b->id => Role::Viewer]);

    (clone $of)->where('administration_id', $this->b->id)->update(['expires_at' => '2026-12-20 12:00:00']);

    expect($access())->toBe([]);
});

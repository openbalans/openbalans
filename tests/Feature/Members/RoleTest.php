<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Members\ChangeRole;
use Openbalans\Platform\Actions\Members\ListMembers;
use Openbalans\Platform\Actions\Members\RemoveMember;
use Openbalans\Platform\Actions\Members\ResumeMember;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Runner\Permissions;
use Tests\Support\Actions\DeleteNote;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNote;
use Tests\Support\Members\HasMembers;

pest()->use(HasMembers::class);

beforeEach(fn () => $this->setUpMembers());

// Written out, so a change in Role does not change what is expected.
$matrix = [
    'owner' => ['read', 'propose', 'post', 'manage', 'read, owner', 'propose, owner', 'post, owner', 'manage, owner'],
    'bookkeeper' => ['read', 'propose', 'post', 'manage'],
    'preparer' => ['read', 'propose'],
    'viewer' => ['read'],
    'nobody' => [],
];

it('gives every role exactly its permissions (API-2, SEC-5)', function (string $role, array $expected): void {
    $user = $this->person('Frits');
    $allowed = [];

    if ($role !== 'nobody') {
        $this->enroll($this->a, $user, Role::from($role));
    }

    foreach ([false, true] as $needsOwner) {
        foreach (Permission::cases() as $permission) {
            $operation = new Operation('notes.test', $permission, needsOwner: $needsOwner);

            if (app(Permissions::class)->allows(new Requester(RequesterKind::User, (string) $user->id), $this->a->id, $operation)) {
                $allowed[] = $permission->value.($needsOwner ? ', owner' : '');
            }
        }
    }

    expect($allowed)->toBe($expected);
})->with(array_map(fn (string $role): array => [$role, $matrix[$role]], array_keys($matrix)));

it('has a matrix with every role', function () use ($matrix): void {
    expect(array_column(Role::cases(), 'value'))->toBe(array_values(array_diff(array_keys($matrix), ['nobody'])));
});

it('gives somebody without membership the same answer as for an administration that does not exist, and logs it (DATA-1)', function (): void {
    $answer = function (int $administration): array {
        $refused = $this->refusal(fn () => $this->ask($this->bram, ReadNote::class, ['id' => $this->noteOfB->id], administration: $administration));

        return [$refused->refusal, $refused->fields, $refused->getMessage(), $refused->getPrevious()];
    };

    expect($answer($this->b->id))->toBe($answer(999_999))->and($answer($this->b->id)[0])->toBe(Refused::FORBIDDEN);

    foreach ($this->logged() as $row) {
        expect([(int) $row->administration_id, $row->requester, $row->result, $row->refusal])
            ->toBe([$this->b->id, "user:{$this->bram->id}", 'refused', 'forbidden']);
    }

    expect($this->logged())->toHaveCount(2);
});

it('lets a bookkeeper manage, but not change members (API-2)', function (string $action, array $input): void {
    $this->signInFreshly();

    expect($this->ask($this->bram, DeleteNote::class, ['id' => $this->noteOfA->id])->body)->toBe('from A')
        ->and($this->refusal(fn () => $this->ask($this->bram, $action, ['user' => $this->cas->id, ...$input]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->storedRole($this->cas))->toBe('preparer');
})->with([
    'role' => [ChangeRole::class, ['role' => 'viewer']],
    'remove' => [RemoveMember::class, []],
    'resume' => [ResumeMember::class, []],
]);

it('ends a membership at its end date, to the second (SEC-11)', function (): void {
    DB::table('memberships')->where('user_id', $this->dina->id)->update(['expires_at' => '2026-12-20 12:00:00']);
    $read = fn () => $this->ask($this->dina, ReadNote::class, ['id' => $this->noteOfA->id]);

    $this->travelTo('2026-12-20 11:59:59 UTC');
    expect($read()->body)->toBe('from A');

    $this->travelTo('2026-12-20 12:00:00 UTC');
    expect($this->refusal($read)->refusal)->toBe(Refused::FORBIDDEN);
});

it('gives a suspended owner nothing', function (): void {
    DB::table('memberships')->where('user_id', $this->anna->id)->update(['suspended_at' => '2026-12-19 12:00:00']);

    expect($this->refusal(fn () => $this->ask($this->anna, ListMembers::class))->refusal)->toBe(Refused::FORBIDDEN);
});

it('applies another role from the next call on (SEC-5)', function (): void {
    $this->signInFreshly();
    $rename = fn () => $this->ask($this->bram, RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'new']);
    $rename();

    $this->ask($this->anna, ChangeRole::class, ['user' => $this->bram->id, 'role' => 'preparer']);

    expect($this->refusal($rename)->refusal)->toBe(Refused::FORBIDDEN);
});

it('refuses everybody but a user who asks for themselves (MCP-2)', function (Closure $requester, EntryPoint $entryPoint): void {
    $requester = $requester((string) $this->anna->id);

    expect($this->refusal(fn () => $this->ask($requester, ReadNote::class, ['id' => $this->noteOfA->id], $entryPoint))->refusal)->toBe(Refused::FORBIDDEN);
})->with([
    'API key' => [fn (string $id): Requester => new Requester(RequesterKind::ApiKey, $id), EntryPoint::Api],
    'API key for the owner' => [fn (string $id): Requester => new Requester(RequesterKind::ApiKey, 'key', new Requester(RequesterKind::User, $id)), EntryPoint::Api],
    'AI for the owner' => [fn (string $id): Requester => new Requester(RequesterKind::Ai, $id, new Requester(RequesterKind::User, $id)), EntryPoint::Mcp],
    'system' => [fn (string $id): Requester => new Requester(RequesterKind::System, $id), EntryPoint::Command],
    'system for the owner' => [fn (string $id): Requester => new Requester(RequesterKind::System, 'import', new Requester(RequesterKind::User, $id)), EntryPoint::Command],
    'owner on behalf of another' => [fn (string $id): Requester => new Requester(RequesterKind::User, $id, new Requester(RequesterKind::User, '999999')), EntryPoint::Screen],
    'other spelling of the number' => [fn (string $id): Requester => new Requester(RequesterKind::User, '0'.$id), EntryPoint::Screen],
    'no number' => [fn (string $id): Requester => new Requester(RequesterKind::User, $id.'.0'), EntryPoint::Screen],
    'number that is too large' => [fn (): Requester => new Requester(RequesterKind::User, str_repeat('9', 30)), EntryPoint::Screen],
]);

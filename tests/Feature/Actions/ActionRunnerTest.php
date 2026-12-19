<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Output;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\NoCurrentAdministration;
use Openbalans\Platform\Runner\Permissions;
use Openbalans\Platform\Trace;
use Openbalans\Platform\Transaction;
use Tests\Fixtures\Actions\HidesModel;
use Tests\Support\Actions\ActsOnNotes;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\DeleteNote;
use Tests\Support\Actions\NoteOutput;
use Tests\Support\Actions\Probe;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\ReadProbe;
use Tests\Support\Actions\RenameNote;
use Tests\Support\Administrations\Note;

pest()->use(ActsOnNotes::class);

$ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, '1'));

it('returns plain output and logs who, what, where and why (AUD-1)', function (): void {
    $this->grant(Permission::Post);
    $this->travelTo('2026-12-19 12:00:00 Europe/Amsterdam');
    $requester = new Requester(RequesterKind::ApiKey, 'key-7', new Requester(RequesterKind::User, '5'));

    $output = $this->act(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'café'], 'Typing error', EntryPoint::Api, $requester);
    $row = (array) $this->logged()->sole();

    expect($output)->toEqual(new NoteOutput($this->noteOfA->id, 'café'))
        ->and($this->bodyOfA())->toBe('café')
        ->and((int) $row['administration_id'])->toBe($this->a->id)
        ->and($row['correlation_id'])->toBe(app(Trace::class)->correlationId())
        ->and(substr((string) $row['occurred_at'], 0, 19))->toBe('2026-12-19 11:00:00')
        ->and(json_decode((string) $row['changes'], true))->toBe(['body' => ['old' => 'from A', 'new' => 'café']])
        ->and(array_slice($row, 4, 6))->toBe([
            'requester' => 'api_key:key-7', 'on_behalf_of' => 'user:5', 'entry_point' => 'api',
            'action' => 'notes.rename', 'subject_type' => 'note', 'subject_id' => (string) $this->noteOfA->id,
        ])
        ->and([$row['reason'], $row['result'], $row['refusal']])->toBe(['Typing error', 'succeeded', null]);
});

it('refuses everything by default, and logs that without the input (SEC-5)', function (): void {
    $refused = $this->refusal(fn () => $this->act(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'secret'], 'secret reason'));
    $row = (array) $this->logged()->sole();

    expect($refused->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->bodyOfA())->toBe('from A')
        ->and([$row['result'], $row['refusal'], $row['action']])->toBe(['refused', 'forbidden', 'notes.rename'])
        ->and([$row['subject_id'], $row['changes'], $row['reason']])->toBe([null, null, null]);
});

it('asks for exactly the permission of the action (API-2)', function (): void {
    $this->grant(Permission::Read, Permission::Propose, Permission::Manage);

    expect($this->refusal(fn () => $this->act(RenameNote::class, ['id' => 1, 'body' => 'x'], 'x'))->refusal)->toBe(Refused::FORBIDDEN);
});

it('refuses and logs a call without a requester', function (): void {
    $this->grant(...Permission::cases());

    $refused = $this->refusal(fn () => $this->in($this->a, fn () => app(Runner::class)->run(CreateNote::class, ['body' => 'x'])));
    $row = $this->logged()->sole();

    expect($refused->refusal)->toBe(Refused::NO_REQUESTER)->and($row->requester)->toBeNull()->and($row->refusal)->toBe('no_requester');
});

it('refuses to run without an administration', function (): void {
    app(Runner::class)->run(CreateNote::class, ['body' => 'x']);
})->throws(NoCurrentAdministration::class);

it('gives the caller the same answer for an administration that does not exist as for one without permission', function (): void {
    $this->a->id = 999_999;

    expect($this->refusal(fn () => $this->act(CreateNote::class, ['body' => 'x']))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->logged())->toHaveCount(0);
});

it('needs a reason when the action says so (AUD-1)', function (?string $reason, string $error): void {
    $this->grant(Permission::Post);

    $refused = $this->refusal(fn () => $this->act(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'x'], $reason));

    expect($refused->refusal)->toBe(Refused::INVALID_INPUT)->and($refused->fields)->toBe(['reason' => $error])
        ->and($this->bodyOfA())->toBe('from A');
})->with([
    'missing' => [null, 'required'],
    'blank' => [" \n", 'required'],
    'too long' => [str_repeat('a', 1001), 'too_long'],
]);

it('gives the same answer for a record of another administration and one that does not exist (DATA-1)', function (): void {
    $this->grant(Permission::Post);
    $rename = fn (int $id): array => (fn (Refused $refused): array => [$refused->refusal, $refused->fields, $refused->getMessage(), $refused->getPrevious()])($this->refusal(fn () => $this->act(RenameNote::class, ['id' => $id, 'body' => 'x'], 'x')));

    expect($rename($this->noteOfB->id))->toBe($rename(999_999))
        ->and($rename(999_999)[0])->toBe(Refused::NOT_FOUND)
        ->and($this->logged()->unique('refusal')->pluck('refusal')->all())->toBe(['not_found']);
    $this->assertNoteOfBIsUntouched();
});

it('leaves what needs confirmation to a person on the screen (MCP-3, AI-1)', function (RequesterKind $kind, EntryPoint $entryPoint, bool $runs): void {
    $this->grant(...Permission::cases());
    $delete = fn () => $this->act(DeleteNote::class, ['id' => $this->noteOfA->id], null, $entryPoint, new Requester($kind, '1'));

    $runs
        ? expect($delete())->toEqual(new NoteOutput($this->noteOfA->id, 'from A'))
        : expect($this->refusal($delete)->refusal)->toBe(Refused::NEEDS_CONFIRMATION);
})->with([
    'user on screen' => [RequesterKind::User, EntryPoint::Screen, true],
    'user through the API' => [RequesterKind::User, EntryPoint::Api, false],
    'user in a job' => [RequesterKind::User, EntryPoint::Job, false],
    'API key on screen' => [RequesterKind::ApiKey, EntryPoint::Screen, false],
    'system' => [RequesterKind::System, EntryPoint::Command, false],
]);

it('lets AI read and propose, but never post or manage (AI-1, MCP-2)', function () use ($ai): void {
    $this->grant(...Permission::cases());

    $this->act(ReadNote::class, ['id' => $this->noteOfA->id], null, EntryPoint::Mcp, $ai);
    $this->act(CreateNote::class, ['body' => 'proposal'], null, EntryPoint::Mcp, $ai);
    $refused = $this->refusal(fn () => $this->act(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'x'], 'x', EntryPoint::Mcp, $ai));

    expect($refused->refusal)->toBe(Refused::NEEDS_CONFIRMATION)
        ->and($this->logged()->pluck('result')->all())->toBe(['succeeded', 'succeeded', 'refused']);
});

it('logs all viewing, with its subject (AUD-4)', function (): void {
    $this->grant(Permission::Read);
    $this->act(ReadNote::class, ['id' => $this->noteOfA->id]);
    $row = $this->logged()->sole();

    expect([$row->action, $row->subject_id, $row->changes])->toBe(['notes.read', (string) $this->noteOfA->id, null]);
});

it('undoes a change that does not name what changed (AUD-1)', function (): void {
    $this->grant(Permission::Post);
    $this->probe(fn () => $this->noteOfA->update(['body' => 'silent']));

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(LogicException::class, 'notes.probe')
        ->and($this->bodyOfA())->toBe('from A')
        ->and($this->logged()->pluck('result')->all())->toBe(['failed']);
});

it('refuses viewing without a subject (AUD-4)', function (): void {
    $this->grant(Permission::Read);
    $this->probe(fn (): null => null);

    $this->act(ReadProbe::class, ['id' => 1]);
})->throws(LogicException::class, 'notes.read_probe');

it('refuses a call without an entry point (AUD-1)', function (): void {
    $this->grant(...Permission::cases());
    app(Trace::class)->set('user:1', null);

    expect($this->refusal(fn () => $this->in($this->a, fn () => app(Runner::class)->run(CreateNote::class, ['body' => 'x'])))->refusal)->toBe(Refused::NO_REQUESTER);
});

it('refuses anybody but AI through MCP, also without the entrance (MCP-2)', function (): void {
    $this->grant(...Permission::cases());
    app(Trace::class)->set('user:1', null, null, EntryPoint::Mcp);

    expect($this->refusal(fn () => $this->in($this->a, fn () => app(Runner::class)->run(CreateNote::class, ['body' => 'x'])))->refusal)->toBe(Refused::FORBIDDEN)
        ->and(DB::table('notes')->count())->toBe(2);
});

it('refuses a change in an action that only reads', function (): void {
    $this->grant(Permission::Read);
    $this->probe(fn (Changes $changes): Changes => $changes->of('note', 1)->changed('body', 'a', 'b'));

    $this->act(ReadProbe::class, ['id' => 1]);
})->throws(LogicException::class, 'notes.read_probe');

it('refuses another administration during an action, and undoes everything (DATA-1)', function (Closure $switch): void {
    $this->grant(Permission::Post);
    $this->probe(function (Changes $changes) use ($switch): void {
        $changes->of('note', 1);
        $this->noteOfA->update(['body' => 'changed']);
        $switch(app(CurrentAdministration::class), $this->b->id);
    });

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(LogicException::class, 'during an action')
        ->and($this->bodyOfA())->toBe('from A')
        ->and($this->logged()->map(fn (stdClass $row): array => [(int) $row->administration_id, $row->result])->all())->toBe([[$this->a->id, 'failed']])
        ->and(app(CurrentAdministration::class)->find())->toBeNull();
    $this->assertNoteOfBIsUntouched();
})->with([
    'set' => [fn (CurrentAdministration $current, int $other) => $current->set($other)],
    'clear' => [fn (CurrentAdministration $current) => $current->set(null)],
    'run' => [fn (CurrentAdministration $current, int $other): null => $current->run($other, fn (): null => null)],
]);

it('accepts the same administration during an action', function (): void {
    $this->grant(Permission::Post);
    $this->probe(function (Changes $changes): void {
        app(CurrentAdministration::class)->set($this->a->id);
        app(CurrentAdministration::class)->run($this->a->id, fn (): Changes => $changes->of('note', 1));
    });

    expect($this->act(Probe::class, ['id' => 1])->body)->toBe('probed');
    app(CurrentAdministration::class)->set($this->b->id);
});

it('refuses a nested action for somebody else or through another entry point', function (EntryPoint $entryPoint, Requester $requester): void {
    $this->grant(...Permission::cases());
    $this->probe(fn (Changes $changes, Runner $runner) => app(Entrance::class)->enter(
        $entryPoint, $requester, $this->a->id, fn (): Output => $runner->run(CreateNote::class, ['body' => 'x']),
    ));

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(LogicException::class, 'nested')
        ->and($this->logged()->pluck('result')->all())->toBe(['failed', 'failed'])
        ->and(DB::table('notes')->count())->toBe(2);
})->with([
    'other requester' => [EntryPoint::Screen, new Requester(RequesterKind::User, '2')],
    'other person behind it' => [EntryPoint::Screen, new Requester(RequesterKind::User, '1', new Requester(RequesterKind::User, '2'))],
    'other entry point' => [EntryPoint::Api, new Requester(RequesterKind::User, '1')],
]);

it('refuses to run inside the transaction of somebody else', function (): void {
    $this->grant(...Permission::cases());

    expect(fn (): mixed => Transaction::run(fn () => $this->act(CreateNote::class, ['body' => 'x'])))->toThrow(LogicException::class, 'outer action')
        ->and($this->logged())->toHaveCount(0)
        ->and($this->act(CreateNote::class, ['body' => 'x'])->body)->toBe('x');
});

it('writes administration data in an action only (ARC-2)', function (Closure $write): void {
    $this->grant(Permission::Read);
    $this->probe(function (Changes $changes) use ($write): void {
        $changes->of('note', 1);
        $write->call($this);
    });

    expect(fn () => $this->in($this->a, fn (): mixed => $write->call($this)))->toThrow(LogicException::class, 'outside an action')
        ->and(fn () => $this->act(ReadProbe::class, ['id' => 1]))->toThrow(LogicException::class, 'outside an action')
        ->and($this->bodyOfA())->toBe('from A')
        ->and(DB::table('notes')->count())->toBe(2);
})->with([
    'create' => [fn () => Note::query()->create(['body' => 'x'])],
    'save' => [fn () => $this->noteOfA->update(['body' => 'x'])],
    'delete' => [fn () => $this->noteOfA->forceDelete()],
    'insert' => [fn () => Note::query()->insert(['body' => 'x'])],
    'insertOrIgnore' => [fn () => Note::query()->insertOrIgnore(['body' => 'x'])],
    'insertGetId' => [fn () => Note::query()->insertGetId(['body' => 'x'])],
    'update' => [fn () => Note::query()->update(['body' => 'x'])],
    'increment' => [fn () => Note::query()->increment('views')],
    'delete by query' => [fn () => Note::query()->toBase()->delete()],
]);

it('lets a nested action write for an action that reads, but not the reader itself', function (): void {
    $this->grant(...Permission::cases());
    $this->probe(function (Changes $changes, Runner $runner): void {
        $changes->of('note', 1);
        $runner->run(CreateNote::class, ['body' => 'x']);
        Note::query()->update(['body' => 'silent']);
    });

    expect(fn () => $this->act(ReadProbe::class, ['id' => 1]))->toThrow(LogicException::class, 'outside an action');
});

it('refuses every permission to somebody without a role (SEC-5)', function (): void {
    $user = new Requester(RequesterKind::User, '1');

    expect(array_filter(Permission::cases(), fn (Permission $permission): bool => app(Permissions::class)->allows($user, $this->a->id, new Operation('notes.test', $permission))))->toBe([]);
});

it('refuses another class in the place of an action', function (mixed $replacement): void {
    $this->grant(Permission::Read);
    app()->bind(ReadNote::class, fn (): mixed => $replacement);

    expect(fn () => $this->act(ReadNote::class, ['id' => $this->noteOfA->id]))->toThrow(Exception::class)
        ->and($this->logged()->sole()->result)->toBe('failed');
})->with(['text' => ['x'], 'object' => [new stdClass]]);

it('refuses output with an object inside a list (ARC-2)', function (): void {
    require_once __DIR__.'/../../Fixtures/Actions/broken.php';
    $this->grant(Permission::Read);

    $this->act(HidesModel::class, ['id' => 1]);
})->throws(LogicException::class, 'plain data');

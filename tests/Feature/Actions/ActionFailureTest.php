<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Models\LoggedAction;
use Tests\Support\Actions\ActsOnNotes;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\DeleteNote;
use Tests\Support\Actions\Probe;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNote;
use Tests\Support\Administrations\Note;

pest()->use(ActsOnNotes::class);

$rename = fn (Runner $runner, int $id, string $body): Output => $runner->run(RenameNote::class, ['id' => $id, 'body' => $body], 'Nested');

it('undoes the change when the log entry cannot be written (AUD-1)', function (): void {
    $this->grant(Permission::Post);
    Exceptions::fake();
    LoggedAction::creating(fn (): never => throw new RuntimeException('The log is full.'));

    expect(fn () => $this->act(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'x'], 'x'))->toThrow(RuntimeException::class, 'The log entry of notes.rename could not be written')
        ->and($this->bodyOfA())->toBe('from A')
        ->and($this->logged())->toHaveCount(0);
    Exceptions::assertReported(RuntimeException::class);
});

it('logs a failure after the rollback, without its message (SEC-12)', function (): void {
    $this->grant(Permission::Post);
    $this->probe(function (Changes $changes): never {
        $changes->of('note', 1)->changed('body', 'old', 'NL00BANK');
        Note::query()->update(['body' => 'half done']);

        throw new RuntimeException('NL00BANK');
    });

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(RuntimeException::class)
        ->and($this->bodyOfA())->toBe('from A')
        ->and($this->logged()->sole()->result)->toBe('failed')
        ->and(json_encode($this->logged()))->not->toContain('NL00BANK');
});

it('runs a nested action in the same transaction, with both logged and one correlation id', function () use ($rename): void {
    $this->grant(Permission::Post);
    $this->probe(function (Changes $changes, Runner $runner) use ($rename): void {
        $changes->of('note', 1);
        $rename($runner, $this->noteOfA->id, 'nested');
    });

    $this->act(Probe::class, ['id' => 1]);

    expect($this->logged()->pluck('action')->all())->toBe(['notes.rename', 'notes.probe'])
        ->and($this->logged()->unique('correlation_id'))->toHaveCount(1)
        ->and($this->bodyOfA())->toBe('nested');
});

it('undoes and does not log a nested success when the outer action fails', function () use ($rename): void {
    $this->grant(Permission::Post);
    $this->probe(function (Changes $changes, Runner $runner) use ($rename): never {
        $rename($runner, $this->noteOfA->id, 'nested');

        throw new RuntimeException('Failed on purpose.');
    });

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(RuntimeException::class)
        ->and($this->bodyOfA())->toBe('from A')
        ->and($this->logged()->map(fn (stdClass $row): array => [$row->action, $row->result])->all())->toBe([['notes.probe', 'failed']]);
});

it('checks the permission of a nested action too, and logs both refusals', function (): void {
    $this->grant(Permission::Post);
    $this->probe(fn (Changes $changes, Runner $runner): Output => $runner->run(CreateNote::class, ['body' => 'x']));

    expect($this->refusal(fn () => $this->act(Probe::class, ['id' => 1]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->logged()->map(fn (stdClass $row): array => [$row->action, $row->refusal])->all())
        ->toBe([['notes.create', 'forbidden'], ['notes.probe', 'forbidden']]);
});

it('keeps the log of a nested refusal that the outer action handles', function (): void {
    $this->grant(Permission::Post);
    $this->probe(function (Changes $changes, Runner $runner): void {
        $changes->of('note', 1);
        $this->refusal(fn (): Output => $runner->run(CreateNote::class, ['body' => 'x']));
    });

    $this->act(Probe::class, ['id' => 1]);

    expect($this->logged()->pluck('result', 'action')->all())->toEqual(['notes.create' => 'refused', 'notes.probe' => 'succeeded']);
});

it('does not let an action hide the failure of a nested action', function () use ($rename): void {
    $this->grant(Permission::Post);
    $this->probe(function (Changes $changes, Runner $runner) use ($rename): void {
        $changes->of('note', 1);
        LoggedAction::creating(fn (LoggedAction $row): null => $row->action === 'notes.rename' && $row->result === 'succeeded' ? throw new RuntimeException('Hidden.') : null);

        try {
            $rename($runner, $this->noteOfA->id, 'nested');
        } catch (RuntimeException) {
        }
    });

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(RuntimeException::class, 'The log entry of notes.rename')
        ->and($this->bodyOfA())->toBe('from A')
        ->and($this->logged()->pluck('result', 'action')->all())->toEqual(['notes.rename' => 'failed', 'notes.probe' => 'failed']);
});

it('refuses a nested action that needs confirmation when the outer one did not ask for it (MCP-3)', function (): void {
    $this->grant(...Permission::cases());
    $this->probe(fn (Changes $changes, Runner $runner): Output => $runner->run(DeleteNote::class, ['id' => $this->noteOfA->id]));

    expect($this->refusal(fn () => $this->act(Probe::class, ['id' => 1]))->refusal)->toBe(Refused::NEEDS_CONFIRMATION)
        ->and(DB::table('notes')->whereNotNull('deleted_at')->count())->toBe(0);
});

it('starts clean after a failure', function (): void {
    $this->grant(Permission::Post, Permission::Read);
    $this->probe(fn (): never => throw new RuntimeException('Failed on purpose.'));

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(RuntimeException::class)
        ->and($this->act(ReadNote::class, ['id' => $this->noteOfA->id])->body)->toBe('from A')
        ->and($this->logged()->pluck('result', 'action')->all())->toEqual(['notes.probe' => 'failed', 'notes.read' => 'succeeded']);
});

it('does not show what it could not log (SEC-12)', function (): void {
    $this->grant(Permission::Post);
    Exceptions::fake();
    LoggedAction::creating(fn (LoggedAction $row) => $row->setAttribute('action', null));
    $thrown = null;

    try {
        $this->act(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'NL00BANK'], 'Because of NL01BANK');
    } catch (Throwable $thrown) {
    }

    Exceptions::assertReported(RuntimeException::class);
    expect($thrown)->toBeInstanceOf(RuntimeException::class)
        ->and((string) $thrown)->not->toContain('NL00BANK')->not->toContain('NL01BANK')->not->toContain('from A')
        ->and($thrown->getPrevious())->toBeNull();
});

it('leaves the bindings out of the message of a failed query (SEC-12)', function (): void {
    foreach (config('database.connections') as $name => $connection) {
        expect($connection['mask_bindings_in_exception_messages'] ?? false)->toBeTrue($name);
    }

    expect(fn () => DB::transaction(fn () => DB::table('notes')->insert(['body' => 'NL00BANK', 'nowhere' => 1])))
        ->toThrow(fn (QueryException $exception) => expect($exception->getMessage())->not->toContain('NL00BANK'));
});

<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\NoCurrentAdministration;
use Openbalans\Platform\Trace;
use Tests\Support\Administrations\ReadNotes;
use Tests\Support\Administrations\UsesNotes;

use function Pest\Laravel\artisan;

pest()->use(UsesNotes::class);

beforeEach(function (): void {
    config(['queue.default' => 'database']);
    ReadNotes::$seen = [];
    ReadNotes::$failures = 0;

    $this->errors = [];
    Event::listen(JobFailed::class, function (JobFailed $event): void {
        $this->errors[] = $event->exception::class;
    });
});

$dispatchAs = function (?int $administration, string $requester, string $correlation, ?ReadNotes $job = null): void {
    app(CurrentAdministration::class)->set($administration);
    app(Trace::class)->set($requester, $correlation);
    dispatch($job ?? new ReadNotes);
    app(CurrentAdministration::class)->set(null);
    app(Trace::class)->set(null, null);
};

it('handles jobs of A and B in succession, each in its own administration (DATA-2, QUE-2)', function () use ($dispatchAs): void {
    $dispatchAs($this->a->id, 'user:1', 'request-a');
    $dispatchAs($this->b->id, 'user:2', 'request-b');
    $dispatchAs($this->a->id, 'user:3', 'request-c');
    $this->work();

    expect(ReadNotes::$seen)->toBe([
        ['event' => 'handle', 'administration' => $this->a->id, 'requester' => 'user:1', 'correlation' => 'request-a', 'notes' => ['from A']],
        ['event' => 'handle', 'administration' => $this->b->id, 'requester' => 'user:2', 'correlation' => 'request-b', 'notes' => ['from B']],
        ['event' => 'handle', 'administration' => $this->a->id, 'requester' => 'user:3', 'correlation' => 'request-c', 'notes' => ['from A']],
    ])->and(app(CurrentAdministration::class)->find())->toBeNull()
        ->and(app(Trace::class)->requester())->toBeNull();
});

it('fails a job without an administration, also right after a job of A (DATA-2)', function () use ($dispatchAs): void {
    $dispatchAs($this->a->id, 'user:1', 'request-a');
    $dispatchAs(null, 'user:1', 'request-b');
    $this->work();

    expect(array_column(ReadNotes::$seen, 'administration'))->toBe([$this->a->id])
        ->and($this->errors)->toBe([NoCurrentAdministration::class]);
});

it('treats a job without our payload as a job without an administration', function () use ($dispatchAs): void {
    $dispatchAs($this->a->id, 'user:1', 'request-a');
    $job = DB::table('jobs')->first();
    $payload = json_decode((string) $job->payload, true);
    expect($payload)->toHaveKey('openbalans');
    unset($payload['openbalans']);
    DB::table('jobs')->update(['payload' => json_encode($payload)]);
    $this->work();

    expect($this->errors)->toBe([NoCurrentAdministration::class]);
});

it('keeps the administration on failure, clears it afterwards and restores it on retry (QUE-2, QUE-3)', function () use ($dispatchAs): void {
    $logged = [];
    Event::listen(MessageLogged::class, function () use (&$logged): void {
        $logged[] = Context::get('correlation_id');
    });
    ReadNotes::$failures = 1;
    $dispatchAs($this->a->id, 'user:1', 'request-a');
    $dispatchAs($this->b->id, 'user:2', 'request-b');
    $this->work();

    expect(array_map(fn (array $seen): array => [$seen['event'], $seen['administration'], $seen['requester'], $seen['notes']], ReadNotes::$seen))->toBe([
        ['handle', $this->a->id, 'user:1', ['from A']],
        ['failed', $this->a->id, 'user:1', ['from A']],
        ['handle', $this->b->id, 'user:2', ['from B']],
    ])->and(app(CurrentAdministration::class)->find())->toBeNull()
        ->and($logged)->toBe(['request-a']);

    ReadNotes::$seen = [];
    artisan('queue:retry', ['id' => ['all']])->assertSuccessful();
    $this->work();

    expect(ReadNotes::$seen)->toBe([
        ['event' => 'handle', 'administration' => $this->a->id, 'requester' => 'user:1', 'correlation' => 'request-a', 'notes' => ['from A']],
    ]);
});

it('runs a released job again in its own administration', function () use ($dispatchAs): void {
    ReadNotes::$failures = 1;
    $job = new ReadNotes;
    $job->tries = 2;
    $dispatchAs($this->a->id, 'user:1', 'request-a', $job);
    $dispatchAs($this->b->id, 'user:2', 'request-b');
    $this->work();

    expect(array_column(ReadNotes::$seen, 'administration'))->toBe([$this->a->id, $this->b->id, $this->a->id]);
});

it('does not restore a model of B in a job of A', function () use ($dispatchAs): void {
    $dispatchAs($this->a->id, 'user:1', 'request-a', new ReadNotes($this->noteOfA));
    $dispatchAs($this->a->id, 'user:1', 'request-a', new ReadNotes($this->noteOfB));
    $this->work();

    expect(array_column(ReadNotes::$seen, 'notes'))->toBe([['from A']])
        ->and($this->errors)->toBe([ModelNotFoundException::class]);
});

it('queues a job returned by a closure before the administration is restored', function (): void {
    app(CurrentAdministration::class)->set($this->b->id);
    $result = $this->in($this->a, fn (): PendingDispatch => ReadNotes::dispatch());
    app(CurrentAdministration::class)->set(null);
    $this->work();

    expect($result)->toBeNull()
        ->and(array_column(ReadNotes::$seen, 'administration'))->toBe([$this->a->id]);
});

it('retries jobs with a model of A and B, without an administration set (QUE-3)', function () use ($dispatchAs): void {
    ReadNotes::$failures = 2;
    $dispatchAs($this->a->id, 'user:1', 'request-a', new ReadNotes($this->noteOfA));
    $dispatchAs($this->b->id, 'user:2', 'request-b', new ReadNotes($this->noteOfB));
    $this->work();
    ReadNotes::$seen = [];
    $this->errors = [];

    artisan('queue:retry', ['id' => ['all']])->assertSuccessful();
    expect(app(CurrentAdministration::class)->find())->toBeNull()
        ->and(app(Trace::class)->requester())->toBeNull();
    $this->work();

    // Laravel retries the newest job first.
    expect(array_column(ReadNotes::$seen, 'notes'))->toBe([['from B'], ['from A']])
        ->and(array_column(ReadNotes::$seen, 'administration'))->toBe([$this->b->id, $this->a->id])
        ->and($this->errors)->toBe([]);
});

it('keeps a failed job without an administration and retries the others (QUE-3)', function () use ($dispatchAs): void {
    ReadNotes::$failures = 3;
    $dispatchAs($this->a->id, 'user:1', 'request-a', new ReadNotes($this->noteOfA));
    $dispatchAs($this->a->id, 'user:1', 'request-x', new ReadNotes($this->noteOfA));
    $dispatchAs($this->b->id, 'user:2', 'request-b', new ReadNotes($this->noteOfB));
    $this->work();
    ReadNotes::$seen = [];

    $broken = DB::table('failed_jobs')->where('payload', 'like', '%request-x%')->sole();
    $payload = json_decode((string) $broken->payload, true);
    unset($payload['openbalans']);
    DB::table('failed_jobs')->where('id', $broken->id)->update(['payload' => json_encode($payload)]);

    artisan('queue:retry', ['id' => ['all']])->expectsOutputToContain("{$broken->uuid} has no administration")->assertSuccessful();

    expect(DB::table('failed_jobs')->pluck('uuid')->all())->toBe([$broken->uuid]);
    $this->work();
    expect(array_column(ReadNotes::$seen, 'notes'))->toEqualCanonicalizing([['from A'], ['from B']]);
});

it('gives the caller its own administration back after a synchronous job', function (int $failures): void {
    ReadNotes::$failures = $failures;
    app(CurrentAdministration::class)->set($this->a->id);
    app(Trace::class)->set('user:1', 'request-a');

    rescue(fn () => dispatch_sync(new ReadNotes(switchTo: $this->b->id)), report: false);

    expect(array_column(ReadNotes::$seen, 'event'))->toContain('handle')
        ->and(app(CurrentAdministration::class)->id())->toBe($this->a->id)
        ->and(app(Trace::class)->requester())->toBe('user:1')
        ->and(Context::get('correlation_id'))->toBe('request-a');
})->with(['success' => 0, 'failure' => 1]);

it('leaves nothing behind after a single job (QUE-2)', function () use ($dispatchAs): void {
    $dispatchAs($this->a->id, 'user:1', 'request-a');
    $this->work(['--once' => true]);

    expect(array_column(ReadNotes::$seen, 'administration'))->toBe([$this->a->id])
        ->and(app(CurrentAdministration::class)->find())->toBeNull()
        ->and(app(Trace::class)->requester())->toBeNull();
});

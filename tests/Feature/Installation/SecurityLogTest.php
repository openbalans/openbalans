<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Openbalans\Core\Actions\Installation\ViewSecurityLog;
use Openbalans\Core\Actions\Probes\InstallationProbe;
use Openbalans\Core\Actions\Probes\InstallationReadProbe;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Models\SecurityEvent;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\Visitor;
use Openbalans\Core\Trace;
use Tests\Support\Installation\HasInstallation;

pest()->use(HasInstallation::class);

beforeEach(function (): void {
    $this->travelTo('2026-12-19 12:00:00 UTC');
    $this->setUpInstallation();
    $this->probe(fn (Changes $changes): Changes => $changes->of('installation', 1)->changed('mode', 'a', 'b'));
});

it('logs who, what and why outside an administration (AUD-1)', function (): void {
    $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1], reason: 'Invented reason');
    $row = $this->securityLog()->sole();

    expect([$row->kind, $row->action, $row->requester, $row->entry_point, $row->subject_type, $row->subject_id, $row->reason, $row->result, $row->refusal, $row->outcome])
        ->toBe(['access', 'probes.installation', "user:{$this->eva->id}", 'screen', 'installation', '1', 'Invented reason', 'succeeded', null, null])
        ->and(json_decode((string) $row->changes, true))->toBe(['mode' => ['old' => 'a', 'new' => 'b']])
        ->and($row->correlation_id)->toBe(app(Trace::class)->correlationId())
        ->and($this->logged())->toHaveCount(0);
});

it('undoes the work when the log entry cannot be written, and the other way around (AUD-1)', function (): void {
    Exceptions::fake();
    $this->probe(function (Changes $changes): void {
        $changes->of('installation', 1);
        $this->person('Frits');
    });
    SecurityEvent::creating(fn (): never => throw new RuntimeException('The log is full.'));
    $run = fn () => $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1]);

    expect($run)->toThrow(RuntimeException::class, 'The log entry of probes.installation could not be written')
        ->and(User::query()->where('name', 'Frits')->exists())->toBeFalse();

    SecurityEvent::flushEventListeners();
    $this->probe(function (Changes $changes): never {
        $changes->of('installation', 1)->changed('body', 'old', 'NL00BANK');
        $this->person('Frits');

        throw new RuntimeException('NL00BANK');
    });

    expect($run)->toThrow(RuntimeException::class, 'NL00BANK')
        ->and(User::query()->where('name', 'Frits')->exists())->toBeFalse()
        ->and($this->securityLog()->sole()->result)->toBe('failed')
        ->and(json_encode($this->securityLog()))->not->toContain('NL00BANK');
});

it('logs a nested refusal next to the outer action', function (): void {
    $this->probe(function (Changes $changes, Runner $runner): void {
        $changes->of('installation', 1);
        $this->refusal(fn (): Output => $runner->run(InstallationReadProbe::class, []));
    });
    $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1]);

    expect($this->securityLog()->pluck('result', 'action')->all())->toEqual(['probes.read_installation' => 'refused', 'probes.installation' => 'succeeded'])
        ->and($this->securityLog()->unique('correlation_id'))->toHaveCount(1);
});

it('never changes or removes a row (AUD-1)', function (Closure $change): void {
    $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1]);
    $row = SecurityEvent::query()->sole();

    expect(fn () => $change($row))->toThrow(LogicException::class, 'never changed or removed')
        ->and($this->securityLog()->sole()->action)->toBe('probes.installation');
})->with([
    'save' => [fn (SecurityEvent $row) => $row->forceFill(['action' => 'x'])->save()],
    'delete' => [fn (SecurityEvent $row) => $row->delete()],
    'update by query' => [fn () => SecurityEvent::query()->update(['action' => 'x'])],
    'update by base query' => [fn () => SecurityEvent::query()->toBase()->update(['action' => 'x'])],
    'update or insert' => [fn (SecurityEvent $row) => SecurityEvent::query()->toBase()->updateOrInsert(['id' => $row->id], ['action' => 'x'])],
    'increment' => [fn () => SecurityEvent::query()->increment('id', 0)],
    'delete by query' => [fn () => SecurityEvent::query()->delete()],
    'upsert' => [fn () => SecurityEvent::query()->upsert([['action' => 'x']], ['id'])],
    'update from' => [fn () => SecurityEvent::query()->toBase()->updateFrom(['action' => 'x'])],
    'truncate' => [fn () => SecurityEvent::query()->truncate()],
]);

it('keeps what changed, and viewing and refusals for a year', function (): void {
    $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1]);
    $this->refusal(fn () => $this->askOutside($this->anna, InstallationProbe::class, ['id' => 1]));
    $this->probe(fn (Changes $changes): Changes => $changes->of('installation', 1));
    $this->askOutside($this->eva, InstallationReadProbe::class, ['id' => 1]);

    $until = $this->securityLog()->map(fn (stdClass $row): ?string => $row->delete_after === null ? null : substr((string) $row->delete_after, 0, 19))->all();

    expect($until)->toBe([null, '2027-12-19 12:00:00', '2027-12-19 12:00:00']);
});

it('does not keep a failed outcome for good, whatever the kind', function (string $outcome, ?string $until): void {
    $this->probe(fn (Changes $changes): Changes => $changes->of('installation', 1)->concluded($outcome));
    $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1]);
    $stored = $this->securityLog()->sole()->delete_after;

    expect($stored === null ? null : substr((string) $stored, 0, 19))->toBe($until);
})->with([['accepted', null], ['wrong_code', '2027-12-19 12:00:00']]);

it('logs the IP address and device with every action on the screen', function (): void {
    app(Visitor::class)->arrive('192.0.2.1', 'Invented browser');
    $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1]);
    $this->refusal(fn () => $this->askOutside($this->anna, InstallationProbe::class, ['id' => 1]));

    expect($this->securityLog()->map(fn (stdClass $row): array => [$row->kind, $row->ip, $row->device])->all())->toBe(array_fill(0, 2, ['access', '192.0.2.1', 'Invented browser']));
});

it('cleans up only what expired, and addresses of people after a year', function (): void {
    $row = fn (string $name, string $occurred, ?string $deleteAfter): bool => DB::table('security_log')->insert([
        'kind' => 'access', 'call_id' => '00000000-0000-4000-8000-000000000000', 'correlation_id' => 'x', 'action' => $name, 'result' => 'succeeded',
        'ip' => '192.0.2.1', 'device' => 'Invented browser', 'occurred_at' => $occurred, 'delete_after' => $deleteAfter,
    ]);
    $row('expired', '2026-12-01 00:00:00', '2026-12-19 12:00:00');
    $row('later', '2026-12-01 00:00:00', '2026-12-19 12:00:01');
    $row('old', '2025-12-19 12:00:00', null);
    $row('almost old', '2025-12-19 12:00:01', null);

    $this->artisan('openbalans:clean-security-log')->assertSuccessful();

    expect($this->securityLog()->map(fn (stdClass $row): array => [$row->action, $row->ip, $row->device])->all())->toBe([
        ['later', '192.0.2.1', 'Invented browser'], ['old', null, null], ['almost old', '192.0.2.1', 'Invented browser'],
    ]);
});

it('cleans up in portions, until nothing expired is left', function (): void {
    $row = ['kind' => 'access', 'call_id' => '00000000-0000-4000-8000-000000000000', 'correlation_id' => 'x', 'action' => 'x.y', 'result' => 'succeeded', 'occurred_at' => '2025-01-01 00:00:00'];

    foreach (range(1, 12) as $ignored) {
        DB::table('security_log')->insert(array_fill(0, 100, [...$row, 'ip' => null, 'delete_after' => '2026-01-01 00:00:00']));
        DB::table('security_log')->insert(array_fill(0, 100, [...$row, 'ip' => '192.0.2.1', 'delete_after' => null]));
    }

    DB::enableQueryLog();
    $this->artisan('openbalans:clean-security-log')->expectsOutputToContain('1200')->assertSuccessful()->run();
    DB::disableQueryLog();
    // Every portion goes on after the last row of the one before, instead of passing it again.
    $starts = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_starts_with($query['query'], 'select') && str_contains($query['query'], 'security_log'))
        ->map(fn (array $query): int => (int) collect($query['bindings'])->last(fn (mixed $binding): bool => is_numeric($binding)))->values();

    expect($starts)->toHaveCount(4)->and([$starts[0], $starts[2]])->toBe([0, 0])->and($starts[1])->toBeGreaterThan(0)->and($starts[3])->toBeGreaterThan(0);

    expect(DB::table('security_log')->count())->toBe(1200)->and(DB::table('security_log')->whereNotNull('ip')->count())->toBe(0);
});

it('cleans up every day', function (): void {
    $events = array_filter(app(Schedule::class)->events(), fn (Event $event): bool => str_contains((string) $event->command, 'openbalans:clean-security-log'));

    expect(array_column($events, 'expression'))->toBe(['0 0 * * *']);
});

it('shows the log to an administrator, newest first and in pages', function (): void {
    $row = ['kind' => 'sign_in', 'call_id' => '00000000-0000-4000-8000-000000000000', 'correlation_id' => 'x', 'action' => 'sign_in.old', 'result' => 'succeeded', 'occurred_at' => '2026-12-01 00:00:00'];
    DB::table('security_log')->insert(array_fill(0, 51, $row));
    $this->askOutside($this->eva, InstallationProbe::class, ['id' => 1], reason: 'Invented reason');

    $page = $this->askOutside($this->eva, ViewSecurityLog::class)->entries;
    $first = $page[0];

    $ofAccess = $this->askOutside($this->eva, ViewSecurityLog::class, ['kind' => 'access'])->entries;

    expect($page)->toHaveCount(50)
        ->and([$first->action, $first->requester, $first->at, $first->reason, $first->changes, $first->subjectType, $first->subjectId])
        ->toBe(['probes.installation', "user:{$this->eva->id}", '2026-12-19T12:00:00Z', 'Invented reason', ['mode' => ['old' => 'a', 'new' => 'b']], 'installation', '1'])
        ->and(array_column($ofAccess, 'action'))->toBe(['installation.view_security_log', 'probes.installation'])
        ->and($this->askOutside($this->eva, ViewSecurityLog::class, ['before' => $page[49]->id])->entries)->toHaveCount(2);
});

it('leaves out what only read, when asked, in the query itself', function (): void {
    $row = ['kind' => 'access', 'call_id' => '00000000-0000-4000-8000-000000000000', 'correlation_id' => 'x', 'result' => 'succeeded', 'occurred_at' => '2026-12-01 00:00:00'];
    DB::table('security_log')->insert([
        [...$row, 'action' => 'probes.changed', 'changes' => '{"mode":{"old":"a","new":"b"}}', 'outcome' => null],
        [...$row, 'action' => 'sign_in.with_password', 'changes' => null, 'outcome' => 'accepted'],
        [...$row, 'action' => 'probes.refused', 'changes' => null, 'outcome' => null, 'result' => 'refused'],
        ...array_fill(0, 60, [...$row, 'action' => 'probes.read', 'changes' => null, 'outcome' => null]),
    ]);

    $events = $this->askOutside($this->eva, ViewSecurityLog::class, ['withoutReads' => true])->entries;

    expect(array_column($events, 'action'))->toBe(['probes.refused', 'sign_in.with_password', 'probes.changed']);
});

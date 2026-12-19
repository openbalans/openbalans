<?php

declare(strict_types=1);

use Illuminate\Broadcasting\PendingBroadcast;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\NoCurrentAdministration;
use Openbalans\Platform\Trace;

it('fails when no administration is set (SEC-5)', function (): void {
    expect(app(CurrentAdministration::class)->find())->toBeNull();

    app(CurrentAdministration::class)->id();
})->throws(NoCurrentAdministration::class);

it('remembers the administration until it is cleared', function (): void {
    app(CurrentAdministration::class)->set(1);
    expect(app(CurrentAdministration::class)->id())->toBe(1);

    app(CurrentAdministration::class)->set(null);
    expect(app(CurrentAdministration::class)->find())->toBeNull();
});

it('restores the previous administration, nested and after an exception', function (): void {
    $current = app(CurrentAdministration::class);

    $inner = $current->run(1, function () use ($current): array {
        $ids = [$current->id(), $current->run(2, fn (): int => $current->id())];

        try {
            $current->run(3, fn (): never => throw new RuntimeException('Failed on purpose.'));
        } catch (RuntimeException) {
            $ids[] = $current->id();
        }

        return $ids;
    });

    expect($inner)->toBe([1, 2, 1])->and($current->find())->toBeNull();
});

it('starts every request and job without an administration or requester', function (): void {
    app(CurrentAdministration::class)->set(1);
    app(Trace::class)->set('user:1', 'abc');

    // Octane and the queue worker do this between requests and jobs.
    app()->forgetScopedInstances();

    expect(app(CurrentAdministration::class)->find())->toBeNull()
        ->and(app(Trace::class)->requester())->toBeNull()
        ->and(app(Trace::class)->correlationId())->not->toBe('abc');
});

it('keeps one correlation id and adds it to the log (QUE-2)', function (): void {
    $id = app(Trace::class)->correlationId();

    expect($id)->toBeUuid()
        ->and(app(Trace::class)->correlationId())->toBe($id)
        ->and(Context::get('correlation_id'))->toBe($id);
});

it('broadcasts an event returned by a closure before the administration is restored', function (): void {
    $seen = [];
    Event::listen('invoice-sent', function () use (&$seen): void {
        $seen[] = app(CurrentAdministration::class)->find();
    });

    $result = app(CurrentAdministration::class)->run(1, fn (): PendingBroadcast => new PendingBroadcast(app('events'), 'invoice-sent'));

    expect($result)->toBeNull()->and($seen)->toBe([1]);
});

it('stays locked until the outermost lock ends', function (): void {
    $current = app(CurrentAdministration::class);

    $current->lock(function () use ($current): void {
        $current->lock(fn (): null => null);

        expect(fn () => $current->set(1))->toThrow(LogicException::class);
    });
    $current->set(1);

    expect($current->id())->toBe(1);
});

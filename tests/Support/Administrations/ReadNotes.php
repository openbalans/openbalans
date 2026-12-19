<?php

declare(strict_types=1);

namespace Tests\Support\Administrations;

use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Trace;
use RuntimeException;
use Throwable;

/** Records what a job can see, and fails as often as asked. */
final class ReadNotes implements ShouldQueue
{
    use Batchable;
    use Queueable;

    /** @var list<array{event: string, administration: int|null, requester: string|null, correlation: string, notes: list<string>}> */
    public static array $seen = [];

    public static int $failures = 0;

    public int $tries = 1;

    public function __construct(private readonly ?Note $note = null, private readonly ?int $switchTo = null) {}

    public function handle(): void
    {
        self::record('handle', $this->note);

        if ($this->switchTo !== null) {
            app(CurrentAdministration::class)->set($this->switchTo);
        }

        if (self::$failures > 0) {
            self::$failures--;

            throw new RuntimeException('Failed on purpose.');
        }
    }

    public function failed(Throwable $exception): void
    {
        self::record('failed', $this->note);
    }

    public static function record(string $event, ?Note $note = null): void
    {
        $notes = $note instanceof Note ? [$note->body] : Note::query()->pluck('body')->all();

        self::$seen[] = [
            'event' => $event,
            'administration' => app(CurrentAdministration::class)->find(),
            'requester' => app(Trace::class)->requester(),
            'correlation' => app(Trace::class)->correlationId(),
            'notes' => $notes,
        ];
    }
}

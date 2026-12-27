<?php

declare(strict_types=1);

namespace Tests\Support\Agents;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Trace;
use Tests\Support\Actions\ReadNote;

/** Dispatched by an agent, and records who it runs as and what the runner said. */
final class ReadAsAgent implements ShouldQueue
{
    use Queueable;

    /** @var list<array<string, string|null>> */
    public static array $seen = [];

    public int $tries = 1;

    public function __construct(private readonly int $note) {}

    public function handle(): void
    {
        $trace = app(Trace::class);
        $seen = ['requester' => $trace->requester(), 'on_behalf_of' => $trace->onBehalfOf(), 'extension' => $trace->extension(), 'entry_point' => $trace->entryPoint()?->value];

        try {
            $seen['outcome'] = app(Runner::class)->run(ReadNote::class, ['id' => $this->note])->body;
        } catch (Refused $refused) {
            $seen['outcome'] = $refused->refusal;
        }

        self::$seen[] = $seen;
    }
}

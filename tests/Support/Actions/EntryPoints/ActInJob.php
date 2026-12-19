<?php

declare(strict_types=1);

namespace Tests\Support\Actions\EntryPoints;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ActInJob implements ShouldQueue
{
    use Queueable;

    /** @var array<string, mixed> */
    public static array $answer = [];

    public function __construct(private readonly ProvenCall $call) {}

    public function handle(): void
    {
        self::$answer = $this->call->answer($this->call->input, $this->call->reason);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Openbalans\Core\Contracts\Actions\OutcomeUnknown;
use RuntimeException;

final class FailingJob implements ShouldQueue
{
    use Queueable;

    public static int $runs = 0;

    public int $tries = 3;

    public function __construct(private readonly bool $isUnknown) {}

    public function handle(): never
    {
        self::$runs++;

        throw $this->isUnknown ? new OutcomeUnknown('notes.create', 'call-1') : new RuntimeException('Failed on purpose.');
    }
}

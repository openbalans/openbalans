<?php

declare(strict_types=1);

namespace Tests\Support\Actions\EntryPoints;

use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Support\Facades\Artisan;
use Openbalans\Platform\Actions\EntryPoint;

final class CommandFixture implements EntryPointFixture
{
    public function entryPoint(): EntryPoint
    {
        return EntryPoint::Command;
    }

    public function send(ProvenCall $call): array
    {
        Artisan::registerCommand(new ClosureCommand('fixtures:act {input} {--reason=}', function () use ($call): void {
            $answer = $call->enter(EntryPoint::Command, json_decode($this->argument('input'), true), $this->option('reason'));
            $this->line(json_encode($answer, JSON_THROW_ON_ERROR));
        }));

        Artisan::call('fixtures:act', ['input' => json_encode($call->input, JSON_THROW_ON_ERROR), '--reason' => $call->reason]);

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }
}

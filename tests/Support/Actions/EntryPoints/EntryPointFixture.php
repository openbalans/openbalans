<?php

declare(strict_types=1);

namespace Tests\Support\Actions\EntryPoints;

use Openbalans\Platform\Actions\EntryPoint;

/** Stands in for a real entry point, with its own way to carry input and output. */
interface EntryPointFixture
{
    public function entryPoint(): EntryPoint;

    /** @return array<string, mixed> */
    public function send(ProvenCall $call): array;
}

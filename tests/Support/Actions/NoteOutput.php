<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class NoteOutput implements Output
{
    public function __construct(public int $id, public string $body) {}
}

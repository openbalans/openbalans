<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class NoteInput implements Input
{
    public function __construct(public int $id) {}
}

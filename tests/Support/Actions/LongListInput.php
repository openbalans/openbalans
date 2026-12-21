<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\ListOf;

final readonly class LongListInput implements Input
{
    /** @param  list<RenameNoteInput>  $notes */
    public function __construct(
        #[ListOf(RenameNoteInput::class, max: 1000)] public array $notes = [],
    ) {}
}

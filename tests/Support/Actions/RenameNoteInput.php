<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class RenameNoteInput implements Input
{
    public function __construct(
        public int $id,
        #[Text(max: 20)]
        public string $body,
    ) {}
}

<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class CreateNoteInput implements Input
{
    public function __construct(
        #[Text(max: 20, newlines: true)]
        public string $body,
        public ?int $views = null,
        public bool $urgent = false,
        public Color $color = Color::Red,
    ) {}
}

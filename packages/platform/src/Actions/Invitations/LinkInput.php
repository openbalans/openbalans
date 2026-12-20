<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use SensitiveParameter;

final readonly class LinkInput implements Input
{
    public function __construct(#[Secret(100)] #[SensitiveParameter] public string $token) {}
}

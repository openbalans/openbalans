<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use SensitiveParameter;

final readonly class LinkInput implements Input
{
    public function __construct(#[Secret(100)] #[SensitiveParameter] public string $token) {}
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use SensitiveParameter;

final readonly class ReusedTokenInput implements Input
{
    /** @param  string  $token  the code or refresh token that came again */
    public function __construct(#[Secret(200)] #[SensitiveParameter] public string $token) {}
}

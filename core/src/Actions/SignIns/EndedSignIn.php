<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class EndedSignIn implements Output
{
    public function __construct(public int $signIn) {}
}

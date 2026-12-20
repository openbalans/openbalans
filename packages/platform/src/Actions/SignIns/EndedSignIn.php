<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Output;

final readonly class EndedSignIn implements Output
{
    public function __construct(public int $signIn) {}
}

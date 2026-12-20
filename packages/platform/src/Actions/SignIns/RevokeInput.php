<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Input;

final readonly class RevokeInput implements Input
{
    public function __construct(public int $signIn) {}
}

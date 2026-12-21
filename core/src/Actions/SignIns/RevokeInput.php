<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class RevokeInput implements Input
{
    public function __construct(public int $signIn) {}
}

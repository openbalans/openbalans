<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class SignInList implements Output
{
    /** @param  list<SignInSummary>  $signIns */
    public function __construct(public array $signIns) {}
}

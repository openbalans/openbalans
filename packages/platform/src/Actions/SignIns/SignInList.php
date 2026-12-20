<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Output;

final readonly class SignInList implements Output
{
    /** @param  list<SignInSummary>  $signIns */
    public function __construct(public array $signIns) {}
}

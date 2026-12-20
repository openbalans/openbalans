<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Output;
use Openbalans\Platform\Actions\SignIns\AppQuestion;

final readonly class StartAppOutcome implements Output
{
    /** One of both is null. */
    public function __construct(public ?AppQuestion $app, public ?LinkFailure $failure) {}
}

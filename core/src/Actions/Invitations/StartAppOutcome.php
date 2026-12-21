<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Actions\SignIns\AppQuestion;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class StartAppOutcome implements Output
{
    /** One of both is null. */
    public function __construct(public ?AppQuestion $app, public ?LinkFailure $failure) {}
}

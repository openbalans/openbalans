<?php

declare(strict_types=1);

namespace Openbalans\Platform\Runner;

use Openbalans\Contracts\Actions\Operation;
use Openbalans\Platform\Actions\Requester;

/** What the runner asks before every action (API-2, SEC-5). */
interface Permissions
{
    /**
     * For AI, both the AI itself and the person behind it have to be allowed.
     *
     * @param  int|null  $administration  null for an operation outside an administration
     */
    public function allows(Requester $requester, ?int $administration, Operation $operation): bool;
}

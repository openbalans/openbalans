<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class MemberInput implements Input
{
    /** @param  int  $user  the number of the user, not of the membership */
    public function __construct(public int $user) {}
}

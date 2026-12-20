<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Input;

final readonly class ListUsersInput implements Input
{
    /** @param  int|null  $after  "next" of the previous page */
    public function __construct(public ?int $after = null) {}
}

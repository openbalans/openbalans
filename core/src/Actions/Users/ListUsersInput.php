<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class ListUsersInput implements Input
{
    /** @param  int|null  $after  "next" of the previous page */
    public function __construct(public ?int $after = null) {}
}

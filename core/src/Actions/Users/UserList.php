<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class UserList implements Output
{
    /**
     * @param  list<UserSummary>  $users
     * @param  int|null  $next  where the next page starts, for "after"; null on the last one
     */
    public function __construct(public array $users, public ?int $next) {}
}

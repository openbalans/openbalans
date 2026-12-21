<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class MemberList implements Output
{
    /** @param  list<MemberOutput>  $members */
    public function __construct(public array $members) {}
}

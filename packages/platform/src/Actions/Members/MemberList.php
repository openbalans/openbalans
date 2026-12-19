<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

use Openbalans\Contracts\Actions\Output;

final readonly class MemberList implements Output
{
    /** @param  list<MemberOutput>  $members */
    public function __construct(public array $members) {}
}

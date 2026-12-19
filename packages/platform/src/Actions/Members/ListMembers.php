<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Platform\Members\Members;

/** @implements Action<ListMembersInput, MemberList> */
#[Operation('members.list', Permission::Read)]
final readonly class ListMembers implements Action
{
    public function __construct(private Members $members) {}

    protected function handle(ListMembersInput $input, Changes $changes): MemberList
    {
        $changes->of('administration', $this->members->administration());

        return new MemberList($this->members->all());
    }
}

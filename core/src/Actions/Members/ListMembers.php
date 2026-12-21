<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Members\Members;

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

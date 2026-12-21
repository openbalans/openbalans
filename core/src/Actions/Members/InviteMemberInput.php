<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class InviteMemberInput implements Input
{
    public function __construct(#[Text(254)] public string $email, public Role $role) {}
}

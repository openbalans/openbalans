<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;

final readonly class InviteMemberInput implements Input
{
    public function __construct(#[Text(254)] public string $email, public Role $role) {}
}

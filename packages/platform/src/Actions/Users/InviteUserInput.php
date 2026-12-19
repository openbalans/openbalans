<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;

final readonly class InviteUserInput implements Input
{
    public function __construct(#[Text(254)] public string $email, public bool $createAdministrations = false, public bool $manageInstallation = false) {}
}

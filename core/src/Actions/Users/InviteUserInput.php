<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class InviteUserInput implements Input
{
    public function __construct(#[Text(254)] public string $email, public bool $createAdministrations = false, public bool $manageInstallation = false) {}
}

<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Accounts;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;

final readonly class InviteAccountInput implements Input
{
    public function __construct(#[Text(254)] public string $email, public bool $createAdministrations = false, public bool $manageInstallation = false) {}
}

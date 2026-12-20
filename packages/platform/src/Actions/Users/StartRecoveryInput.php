<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use SensitiveParameter;

final readonly class StartRecoveryInput implements Input
{
    /** @param  int  $user  to whom the address belonged when somebody looked, see PreviewRecovery */
    public function __construct(#[Text(254)] #[SensitiveParameter] public string $email, public int $user) {}
}

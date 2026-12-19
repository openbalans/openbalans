<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;

final readonly class AssignOwnerInput implements Input
{
    /** @param  int  $user  to whom the address belonged when somebody looked, see PreviewOwner */
    public function __construct(public int $administration, #[Text(254)] public string $email, public int $user) {}
}

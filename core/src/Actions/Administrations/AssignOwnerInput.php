<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class AssignOwnerInput implements Input
{
    /** @param  int  $user  to whom the address belonged when somebody looked, see PreviewOwner */
    public function __construct(public int $administration, #[Text(254)] public string $email, public int $user) {}
}

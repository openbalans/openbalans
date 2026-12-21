<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class OwnerInput implements Input
{
    public function __construct(public int $administration, #[Text(254)] public string $email) {}
}

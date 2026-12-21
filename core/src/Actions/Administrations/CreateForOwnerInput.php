<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class CreateForOwnerInput implements Input
{
    public function __construct(
        #[Text(100)] public string $name,
        #[Text(254)] public string $ownerEmail,
        #[Text(3)] public string $currency = 'EUR',
    ) {}
}

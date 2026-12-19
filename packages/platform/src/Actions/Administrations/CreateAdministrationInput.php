<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;

final readonly class CreateAdministrationInput implements Input
{
    public function __construct(#[Text(100)] public string $name, #[Text(3)] public string $currency = 'EUR') {}
}

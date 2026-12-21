<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class CreateAdministrationInput implements Input
{
    public function __construct(#[Text(100)] public string $name, #[Text(3)] public string $currency = 'EUR') {}
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class PreviewAgentPersonInput implements Input
{
    public function __construct(#[Text(254)] public string $email) {}
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Actions\Extensions\AdministrationChoice;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\ListOf;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class GrantAgentInput implements Input
{
    /**
     * @param  int  $client  the OAuth client, by its number
     * @param  list<AdministrationChoice>  $administrations  at least one
     * @param  bool  $propose  only where the person is an owner; elsewhere it reads
     */
    public function __construct(
        public int $client,
        #[Text(100)] public string $label,
        #[Text(100)] public string $extension,
        #[ListOf(AdministrationChoice::class, 100)] public array $administrations = [],
        public bool $propose = false,
    ) {}
}

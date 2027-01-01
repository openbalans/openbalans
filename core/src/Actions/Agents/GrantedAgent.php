<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class GrantedAgent implements Output
{
    /**
     * @param  list<int>  $administrations  in the order chosen
     * @param  list<int>  $proposingIn  those where it may propose too
     */
    public function __construct(public int $id, public string $label, public string $extension, public array $administrations, public array $proposingIn) {}
}

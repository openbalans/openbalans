<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Output;

final readonly class OwnerPreview implements Output
{
    /**
     * @param  list<CurrentOwner>  $owners
     * @param  string  $accountMadeOn  as YYYY-MM-DD
     */
    public function __construct(public string $administration, public array $owners, public Person $person, public string $accountMadeOn) {}
}

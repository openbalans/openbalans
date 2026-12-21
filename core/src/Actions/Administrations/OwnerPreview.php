<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class OwnerPreview implements Output
{
    /**
     * @param  list<CurrentOwner>  $owners
     * @param  string  $accountMadeOn  as YYYY-MM-DD
     * @param  Person|null  $invitedBy  who said that the address belongs to this person, which nobody checked; null for the first administrator
     */
    public function __construct(
        public string $administration,
        public array $owners,
        public Person $person,
        public string $accountMadeOn,
        public ?Person $invitedBy,
    ) {}
}

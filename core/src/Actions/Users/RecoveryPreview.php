<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Administrations\Person;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class RecoveryPreview implements Output
{
    /**
     * @param  string  $accountMadeOn  as YYYY-MM-DD
     * @param  Person|null  $invitedBy  who said that the address belongs to this person, which nobody checked; null for the first administrator
     */
    public function __construct(public Person $person, public string $accountMadeOn, public ?Person $invitedBy) {}
}

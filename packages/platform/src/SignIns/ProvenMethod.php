<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

/** A method that works, or the new half of one, ready to be stored. */
final readonly class ProvenMethod
{
    /**
     * @param  string  $name  as in sign_ins.method
     * @param  array<string, mixed>  $user  values of the user
     * @param  array{credential_id: string, credential: string}|null  $passkey
     */
    public function __construct(public string $name, public array $user, public ?array $passkey = null) {}
}

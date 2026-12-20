<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/** Argon2id, with the cost of config/hashing.php. The hasher stops with an error when PHP has no Argon2id. */
final readonly class Passwords
{
    public function __construct(private Repository $config) {}

    public function hash(#[SensitiveParameter] string $password): string
    {
        return Hash::make($password);
    }

    /** Takes as long for somebody who does not exist or has no password, so the time tells nothing. */
    public function check(#[SensitiveParameter] string $password, #[SensitiveParameter] ?string $hash): bool
    {
        $isRight = Hash::check($password, $hash ?? $this->hashOfNobody());

        return $isRight && $hash !== null;
    }

    /** A new hash when the cost has changed since this one, otherwise null. */
    public function renewed(#[SensitiveParameter] string $password, #[SensitiveParameter] string $hash): ?string
    {
        return Hash::needsRehash($hash) ? $this->hash($password) : null;
    }

    /** Asks for the same work as a real hash, with a salt and result of zeros. */
    private function hashOfNobody(): string
    {
        return sprintf(
            '$argon2id$v=19$m=%d,t=%d,p=%d$%s$%s',
            $this->config->integer('hashing.argon.memory'), $this->config->integer('hashing.argon.time'), $this->config->integer('hashing.argon.threads'),
            str_repeat('A', 22), str_repeat('A', 43),
        );
    }
}

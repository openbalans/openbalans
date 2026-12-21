<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Money;

use LogicException;

/**
 * Unserializing skips the constructor and its checks. Jobs and caches carry plain values instead.
 *
 * @internal
 */
trait RefusesSerialization
{
    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Store plain values instead of a money object.');
    }

    /** @param array<string, mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('Restore a money object from plain values.');
    }
}

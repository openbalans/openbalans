<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use PDO;
use RuntimeException;

/** Cannot end a transaction, in either way. */
final class BrokenConnection extends PDO
{
    public function commit(): never
    {
        throw new RuntimeException('The disk is full.');
    }

    public function rollBack(): never
    {
        throw new RuntimeException('The rollback failed.');
    }
}

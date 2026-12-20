<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use RuntimeException;
use SensitiveParameter;

/** The list that bin/build-leaked-passwords made, so no password or part of it leaves the server. */
final readonly class LeakedPasswords
{
    private const string FILE = __DIR__.'/../../data/leaked-passwords.txt';

    public function contains(#[SensitiveParameter] string $password): bool
    {
        $list = file_get_contents(self::FILE);

        if ($list === false) {
            throw new RuntimeException('The list of leaked passwords cannot be read.');
        }

        return str_contains($list, "\n".substr(hash('sha256', $password), 0, 10)."\n");
    }
}

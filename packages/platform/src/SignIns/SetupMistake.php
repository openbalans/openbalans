<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use RuntimeException;

/**
 * Why somebody cannot go on with what they sent. Throw it before anything is changed: whoever catches it makes it an outcome,
 * so a counter stays.
 */
final class SetupMistake extends RuntimeException
{
    /**
     * @param  string  $failure  the code for whoever tries
     * @param  array<string, string>  $fields  a code per input field
     * @param  SignInResult|null  $guess  what really happened when it can be guessing, which counts and is logged
     */
    public function __construct(public readonly string $failure, public readonly array $fields = [], public readonly ?SignInResult $guess = null)
    {
        parent::__construct("This cannot be set up: {$failure}.");
    }
}

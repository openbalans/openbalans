<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

use InvalidArgumentException;
use RuntimeException;

/** The expected "no" of an action, with a fixed code (API-4). Anything else that is thrown counts as a failure. */
final class Refused extends RuntimeException
{
    public const string FORBIDDEN = 'forbidden';

    public const string INVALID_INPUT = 'invalid_input';

    public const string NEEDS_CONFIRMATION = 'needs_confirmation';

    public const string NEEDS_FRESH_SIGN_IN = 'needs_fresh_sign_in';

    /** Nobody asks, or it is unknown through which entry point. */
    public const string NO_REQUESTER = 'no_requester';

    public const string NOT_FOUND = 'not_found';

    /**
     * @param  string  $refusal  ends up in the log, so it never holds data
     * @param  array<string, string>  $fields  a code per input field
     */
    public function __construct(public readonly string $refusal, public readonly array $fields = [])
    {
        if (preg_match('/^[a-z][a-z_]{0,49}$/D', $refusal) !== 1) {
            throw new InvalidArgumentException('The code of a refusal has only lowercase letters and underscores, at most 50.');
        }

        parent::__construct("The action was refused: {$refusal}.");
    }
}

<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class SignInOutcome implements Output
{
    /** One code for every reason, so nobody learns whether somebody has the email address or which part was wrong. */
    public const string FAILED = 'sign_in_failed';

    /** Too many failures from this IP address, whoever they tried. */
    public const string TOO_MANY = 'too_many_attempts';

    /**
     * @param  string|null  $token  for SignInSession only, never shown; null when it failed
     * @param  int|null  $secondsToWait  with TOO_MANY only
     */
    public function __construct(public ?string $token, public ?string $failure, public ?int $secondsToWait) {}
}

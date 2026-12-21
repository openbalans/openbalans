<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;

/**
 * Why a link did not do what was asked. An outcome and no refusal, because the counter of failures has to stay. Only somebody who
 * is a member already gets a refusal, MemberRefusal::ALREADY_MEMBER: that is no guessing, so it does not count.
 */
final readonly class LinkFailure implements Output
{
    /** One code for every reason, so nobody learns whether a link ever existed. */
    public const string INVALID_LINK = 'invalid_link';

    /** Too many failures with links from this IP address. */
    public const string TOO_MANY = SignInOutcome::TOO_MANY;

    /** The address has an account, so its owner signs in and opens the link again. */
    public const string SIGN_IN_FIRST = 'sign_in_first';

    /** The link is good and still works; see the fields. */
    public const string INVALID_INPUT = Refused::INVALID_INPUT;

    /**
     * @param  int|null  $secondsToWait  with TOO_MANY only
     * @param  array<string, string>  $fields  a code per input field, with INVALID_INPUT only
     */
    public function __construct(public string $code, public ?int $secondsToWait, public array $fields) {}
}

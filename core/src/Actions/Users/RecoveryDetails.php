<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Output;

/** All that somebody with only a link may know about the account. */
final readonly class RecoveryDetails implements Output
{
    /** @param  list<ProofKind>  $proofs  that this person can still use; empty for somebody with only a passkey, or after ten wrong ones */
    public function __construct(public string $email, public array $proofs) {}
}

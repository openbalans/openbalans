<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

/** The old secrets that show whose account it is. No app code: six digits can be guessed, or asked for by phone (ADR-0013). */
enum ProofKind: string
{
    case Password = 'password';
    case RecoveryCode = 'recovery_code';
}

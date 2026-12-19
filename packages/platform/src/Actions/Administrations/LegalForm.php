<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

enum LegalForm: string
{
    case SoleTrader = 'sole_trader';
    case PrivateLimitedCompany = 'private_limited_company';
}

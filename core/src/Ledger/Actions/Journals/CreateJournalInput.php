<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Journals;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Ledger\Actions\MaxLength;

/** A bank or cash journal needs an account and a currency; the others have neither. */
final readonly class CreateJournalInput implements Input
{
    public function __construct(
        #[Text(MaxLength::CODE)] public string $code,
        #[Text(MaxLength::NAME)] public string $name,
        public JournalType $type,
        #[Text(MaxLength::ID)] public ?string $account = null,
        #[Text(max: 3)] public ?string $currency = null,
    ) {}
}

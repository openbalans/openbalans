<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Journals;

use Openbalans\Contracts\Actions\Input;

/** All journals of the administration, also the blocked ones. */
final readonly class ListJournalsInput implements Input {}

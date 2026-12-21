<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Console;

use Illuminate\Console\Command;
use Openbalans\Core\Ledger\LedgerTriggers;

use function implode;

final class CheckTriggers extends Command
{
    protected $signature = 'ledger:check-triggers';

    protected $description = 'Check that the database still has every trigger that protects the ledger, for use after a restore, as the user that runs migrations';

    public function handle(): int
    {
        $missing = LedgerTriggers::missing();

        if ($missing !== []) {
            $this->components->error('Missing or switched off: '.implode(', ', $missing).'.');

            return self::FAILURE;
        }

        $this->components->info('Every trigger is in place.');

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Openbalans\Core\Ledger\LedgerTriggers;

return new class extends Migration
{
    public function up(): void
    {
        LedgerTriggers::create();
    }

    public function down(): void
    {
        LedgerTriggers::drop();
    }
};

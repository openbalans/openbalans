<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The package of the extension that a requester acted through (AUD-1). */
    public function up(): void
    {
        foreach (['action_log', 'security_log'] as $log) {
            Schema::table($log, function (Blueprint $table): void {
                $table->string('extension', 100)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['action_log', 'security_log'] as $log) {
            Schema::table($log, function (Blueprint $table): void {
                $table->dropColumn('extension');
            });
        }
    }
};

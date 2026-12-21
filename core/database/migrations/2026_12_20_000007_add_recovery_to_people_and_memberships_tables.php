<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', fn (Blueprint $table) => $table->unsignedInteger('proof_failures')->default(0));
        Schema::table('memberships', fn (Blueprint $table) => $table->boolean('suspended_by_recovery')->default(false));
    }

    public function down(): void
    {
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn('suspended_by_recovery'));
        Schema::table('people', fn (Blueprint $table) => $table->dropColumn('proof_failures'));
    }
};

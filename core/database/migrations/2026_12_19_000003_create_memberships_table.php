<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administration_id')->constrained();
            $table->foreignId('user_id')->index()->constrained('people');
            $table->string('role', 20);
            $table->string('purpose', 20)->default('member');
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('suspended_at')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('people');
            $table->timestamps();
            $table->unique(['administration_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};

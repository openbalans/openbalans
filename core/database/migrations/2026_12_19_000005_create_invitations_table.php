<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table): void {
            $table->id();
            $table->string('purpose', 20);
            $table->foreignId('administration_id')->nullable()->index()->constrained();
            $table->string('role', 20)->nullable();
            // JSON as text, so every database stores it the same way.
            $table->string('installation_rights')->nullable();
            $table->string('email', 254)->nullable();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('people');
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['invited_by', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};

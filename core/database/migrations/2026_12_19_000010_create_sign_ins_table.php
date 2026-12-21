<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sign_ins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->index()->constrained('people');
            $table->char('token_hash', 64)->unique();
            $table->string('method', 20);
            $table->dateTime('confirmed_at');
            $table->unsignedInteger('confirm_failures')->default(0);
            $table->dateTime('last_seen_at');
            $table->dateTime('expires_at')->index();
            $table->dateTime('revoked_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('device')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_ins');
    }
};

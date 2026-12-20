<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sign_in_brakes', function (Blueprint $table): void {
            $table->string('id', 100)->primary();
            // JSON as text, so every database stores it the same way.
            $table->text('failures');
            $table->dateTime('wait_logged_until')->nullable();
            $table->dateTime('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_brakes');
    }
};

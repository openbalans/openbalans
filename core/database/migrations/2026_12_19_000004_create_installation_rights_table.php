<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installation_rights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('people');
            $table->string('right', 30);
            $table->foreignId('granted_by')->nullable()->constrained('people');
            $table->timestamps();
            $table->unique(['user_id', 'right']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_rights');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('action_log', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administration_id')->constrained();
            $table->uuid('call_id');
            $table->string('correlation_id')->index();
            $table->string('requester', 100)->nullable();
            $table->string('on_behalf_of', 100)->nullable();
            $table->string('entry_point', 20)->nullable();
            $table->string('action', 100);
            $table->string('subject_type', 100)->nullable();
            $table->string('subject_id', 100)->nullable();
            // JSON as text, so every database stores it the same way.
            $table->longText('changes')->nullable();
            $table->text('reason')->nullable();
            $table->string('result', 20);
            $table->string('refusal', 50)->nullable();
            $table->dateTime('occurred_at');
            $table->index(['administration_id', 'id']);
            $table->index(['administration_id', 'call_id']);
            $table->index(['administration_id', 'subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('action_log');
    }
};

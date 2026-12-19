<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_log', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20);
            $table->uuid('call_id')->index();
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
            $table->string('outcome', 50)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('device')->nullable();
            $table->dateTime('occurred_at')->index();
            $table->dateTime('delete_after')->nullable()->index();
            $table->index(['kind', 'id']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_log');
    }
};

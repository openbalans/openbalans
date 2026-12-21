<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array COLUMNS = [
        'password', 'totp_secret', 'totp_confirmed_at', 'totp_last_window', 'password_failures', 'code_failures', 'password_wait_until', 'blocked_at',
    ];

    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->string('password')->nullable();
            $table->text('totp_secret')->nullable();
            $table->dateTime('totp_confirmed_at')->nullable();
            $table->unsignedBigInteger('totp_last_window')->nullable();
            $table->unsignedInteger('password_failures')->default(0);
            $table->unsignedInteger('code_failures')->default(0);
            $table->dateTime('password_wait_until')->nullable();
            $table->dateTime('blocked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};

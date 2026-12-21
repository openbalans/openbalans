<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ParagonIE\ConstantTime\Base64UrlSafe;

return new class extends Migration
{
    public function up(): void
    {
        // Random, and nothing looks somebody up by it, so it needs no index.
        Schema::table('people', fn (Blueprint $table) => $table->string('webauthn_handle', 43)->nullable());

        foreach (DB::table('people')->pluck('id') as $id) {
            DB::table('people')->where('id', $id)->update(['webauthn_handle' => Base64UrlSafe::encodeUnpadded(random_bytes(32))]);
        }

        Schema::table('people', fn (Blueprint $table) => $table->string('webauthn_handle', 43)->nullable(false)->change());
    }

    public function down(): void
    {
        Schema::table('people', fn (Blueprint $table) => $table->dropColumn('webauthn_handle'));
    }
};

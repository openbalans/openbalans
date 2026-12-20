<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\Members\CommitsChanges;
use Tests\Support\Members\MakesMembers;
use Tests\Support\SignIns\FakePasskey;

// Without a transaction around it, as when an administrator migrates: SQLite makes the table again, which it cannot do inside one.
pest()->use(CommitsChanges::class, MakesMembers::class);

it('gives people from before a handle of their own, and keeps what belongs to them', function (): void {
    $people = [$this->person('Anna'), $this->person('Bram')];
    $passkey = new FakePasskey()->belongsTo($people[0]);
    $before = DB::table('users')->pluck('webauthn_handle');
    $migration = require base_path('packages/platform/database/migrations/2026_12_20_000001_add_webauthn_handle_to_users_table.php');
    $migration->down();
    $migration->up();
    $filled = DB::table('users')->pluck('webauthn_handle');

    expect($filled->unique())->toHaveCount(2)->and($filled->intersect($before))->toHaveCount(0)
        ->and($filled->every(fn (string $handle): bool => strlen(Base64UrlSafe::decodeNoPadding($handle)) === 32))->toBeTrue()
        ->and((int) DB::table('passkeys')->sole()->user_id)->toBe($people[0]->id)->and((int) DB::table('passkeys')->value('id'))->toBe($passkey->id);
});

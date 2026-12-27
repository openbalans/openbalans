<?php

declare(strict_types=1);

// Makes a new database for the browser tests, with invented people who can sign in: one per screen size, because an app
// code works only once, and two administrators for the admin screens. Run by playwright.config.js.

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Models\GrantedRight;
use Openbalans\Core\Models\User;
use Tests\Support\SignIns\FakePasskey;
use Tests\Support\SignIns\MakesSignInMethods;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$file = (string) config('database.connections.sqlite.database');

if (config('database.default') !== 'sqlite' || basename($file) !== 'browser.sqlite') {
    exit("Only for the browser tests.\n");
}

file_put_contents($file, '');
Artisan::call('migrate', ['--force' => true]);

$people = new class
{
    use MakesSignInMethods;

    public function add(string $project, bool $isAdministrator = false): FakePasskey
    {
        $user = new User;
        $user->forceFill(['name' => "Invented {$project}", 'email' => "{$project}@example.org"]);
        $this->giveMethod($user);

        if ($isAdministrator) {
            GrantedRight::query()->create(['user_id' => $user->id, 'right' => InstallationRight::ManageInstallation]);
        }

        $passkey = new FakePasskey;
        $passkey->belongsTo($user);

        return $passkey;
    }
};

$passkeys = [];

// A passkey counts its uses, so each test file has its own people.
foreach (['360px', '1280px', 'admin-360px', 'admin-1280px'] as $project) {
    $passkey = $people->add($project, str_starts_with($project, 'admin-'));
    $passkeys[$project] = ['credentialId' => base64_encode($passkey->id), 'userHandle' => base64_encode($passkey->handle), 'privateKey' => $passkey->privateKey()];
}

file_put_contents(dirname($file).'/browser-passkeys.json', json_encode($passkeys, JSON_THROW_ON_ERROR));

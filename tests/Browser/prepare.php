<?php

declare(strict_types=1);

// Makes a new database for the browser tests, with invented people who can sign in: one per screen size, because an app
// code works only once, two administrators for the admin screens, two owners of invented books for the entries, and two
// people who give an invented agent's client access with OAuth.
// Run by playwright.config.js.

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Extensions\EnableExtension;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Administrations\WriteAccess;
use Openbalans\Core\Agents\OAuth\OAuthClients;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\SetUpLedger;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Models\GrantedRight;
use Openbalans\Core\Models\Membership;
use Openbalans\Core\Models\User;
use Openbalans\Core\Runner\Permissions;
use Tests\Support\Actions\FixedPermissions;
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

    public ?User $user = null;

    public function add(string $project, bool $isAdministrator = false): FakePasskey
    {
        $user = new User;
        $user->forceFill(['name' => "Invented {$project}", 'email' => "{$project}@example.org"]);
        $this->giveMethod($user);
        $this->user = $user;

        if ($isAdministrator) {
            GrantedRight::query()->create(['user_id' => $user->id, 'right' => InstallationRight::ManageInstallation]);
        }

        $passkey = new FakePasskey;
        $passkey->belongsTo($user);

        return $passkey;
    }
};

$passkeys = [];

// Invented books in December 2026: final, proposed by an agent, a draft, and a draft out of balance by 9 cents.
$books = function (User $owner): void {
    $administration = Administration::query()->create(['name' => 'Bloemenatelier Verzonnen']);
    app(CurrentAdministration::class)->run($administration->id, fn (): Membership => app(WriteAccess::class)->during(
        true, fn (): Membership => Membership::query()->create(['user_id' => $owner->id, 'role' => Role::Owner]),
    ));
    $ask = fn (Requester $who, string $action, array $input, EntryPoint $entryPoint = EntryPoint::Screen): mixed => app(Entrance::class)
        ->enter($entryPoint, $who, $administration->id, fn (): mixed => app(Runner::class)->run($action, $input));
    $person = new Requester(RequesterKind::User, (string) $owner->id);
    $ask($person, SetUpLedger::class, ['legalForm' => 'sole_trader', 'startsOn' => '2026-01-01', 'endsOn' => '2026-12-31']);
    $id = fn (string $table, string $code): string => (string) DB::table($table)->where('administration_id', $administration->id)->where('code', $code)->value('uuid');
    $line = fn (string $account, int $amount): array => ['account' => $id('accounts', $account), 'amount' => $amount, 'baseAmount' => $amount, 'currency' => 'EUR'];
    $entry = fn (string $journal, string $date, string $description, array $lines): array => ['journal' => $id('journals', $journal), 'entryDate' => $date, 'description' => $description, 'lines' => $lines];

    $rent = $ask($person, DraftEntry::class, $entry('INK', '2026-12-01', 'Huur winkelpand december', [$line('4100', 100000), $line('1520', 21000), $line('1600', -121000)]));
    $ask($person, PostEntry::class, ['entry' => $rent->id, 'seen' => $rent->fingerprint]);
    // As the agent of the owner through MCP, which may only propose (AI-1).
    app()->instance(Permissions::class, new FixedPermissions([Permission::Propose]));
    $ask(new Requester(RequesterKind::Ai, 'agent-1', $person), DraftEntry::class, $entry('KAS', '2026-12-16', 'Contante verkoop winkel', [$line('1000', 51230), $line('8110', -47000), $line('1510', -4230)]), EntryPoint::Mcp);
    app()->forgetInstance(Permissions::class);
    $ask($person, DraftEntry::class, $entry('INK', '2026-12-17', 'Bloemen en vazen kerstweek', [$line('7000', 124000), $line('7000', 38500), $line('1520', 19245), $line('1600', -181754)]));
    $ask($person, DraftEntry::class, $entry('INK', '2026-12-18', 'Vazen en lint voor de winkel', [$line('7000', 35000), $line('1520', 7350), $line('1600', -42350)]));
};

// One administration the person owns and one they only view, for the consent page of OAuth (ADR-0021).
$clients = [];
$consent = function (User $person, string $project) use (&$clients): void {
    foreach (['Kapsalon Verzonnen' => Role::Owner, 'Stichting Bedacht' => Role::Viewer] as $name => $role) {
        $administration = Administration::query()->create(['name' => $name]);
        app(CurrentAdministration::class)->run($administration->id, fn (): Membership => app(WriteAccess::class)->during(
            true, fn (): Membership => Membership::query()->create(['user_id' => $person->id, 'role' => $role]),
        ));
    }

    $clients[$project] = app(OAuthClients::class)->register(['client_name' => 'Invented assistant', 'redirect_uris' => ['http://127.0.0.1:8124/callback']])->client_id;
};

// A passkey counts its uses, so each test file has its own people.
foreach (['360px', '1280px', 'admin-360px', 'admin-1280px', 'books-360px', 'books-1280px', 'oauth-360px', 'oauth-1280px'] as $project) {
    $passkey = $people->add($project, str_starts_with($project, 'admin-'));
    $passkeys[$project] = ['credentialId' => base64_encode($passkey->id), 'userHandle' => base64_encode($passkey->handle), 'privateKey' => $passkey->privateKey()];

    if (str_starts_with($project, 'books-')) {
        $books($people->user);
    }

    if (str_starts_with($project, 'oauth-')) {
        $consent($people->user, $project);
    }
}

$system = new Requester(RequesterKind::System, 'command');
app(Entrance::class)->enterInstallation(EntryPoint::Command, $system, fn (): mixed => app(Runner::class)->run(EnableExtension::class, [
    'package' => 'openbalans/mcp', 'allAdministrations' => true, 'capabilities' => [['capability' => 'read'], ['capability' => 'propose']],
]));
file_put_contents(dirname($file).'/browser-oauth.json', json_encode($clients, JSON_THROW_ON_ERROR));

file_put_contents(dirname($file).'/browser-passkeys.json', json_encode($passkeys, JSON_THROW_ON_ERROR));

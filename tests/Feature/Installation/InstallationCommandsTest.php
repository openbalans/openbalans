<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Installation\SecurityLogPage;
use Openbalans\Core\Actions\Installation\SettingList;
use Openbalans\Core\Actions\Installation\SettingOutput;
use Openbalans\Core\Actions\Installation\StartInstallation;
use Openbalans\Core\Actions\Installation\ViewSecurityLog;
use Openbalans\Core\Actions\Installation\ViewSettings;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Installation\Settings;
use Openbalans\Core\Invitations\InvitationLinks;
use Openbalans\Core\Invitations\RecoveryLinks;
use Openbalans\Core\Models\GrantedRight;
use Openbalans\Core\Models\SecurityEvent;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Installation\HasInstallation;

pest()->use(HasInstallation::class);

beforeEach(function (): void {
    $this->setUpInstallation();
    config(['app.url' => 'https://books.example.org', 'app.key' => 'base64:aW52ZW50ZWQ=']);
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $eva = new Requester(RequesterKind::User, (string) $this->eva->id);

    SameEverywhere::prove(ViewSettings::class, [], new SettingList(app(Settings::class)->all()), requester: $eva);
    SameEverywhere::prove(ViewSecurityLog::class, ['kind' => 'sign_in'], new SecurityLogPage([]), requester: $eva);
});

it('makes a link for the first administrator', function (): void {
    GrantedRight::query()->delete();

    expect(Artisan::call('openbalans:install'))->toBe(0);
    preg_match('~https://books\.example\.org/invitation#([0-9a-f]{64})~', Artisan::output(), $link);

    expect(app(InvitationLinks::class)->open($link[1] ?? '')->email)->toBeNull()
        ->and($this->securityLog()->sole()->entry_point)->toBe('command');
});

it('makes no link when there is an administrator', function (): void {
    $this->artisan('openbalans:install')->expectsOutputToContain('openbalans:recover')->assertFailed();

    expect(DB::table('invitations')->count())->toBe(0);
});

it('says what to do when the row to lock is gone', function (): void {
    GrantedRight::query()->delete();
    DB::table('installation')->delete();

    expect(fn () => $this->askOutside($this->command(), StartInstallation::class, [], EntryPoint::Command))->toThrow(LogicException::class, 'installation has lost its only row')
        ->and(Artisan::call('openbalans:install'))->toBe(1);
    preg_match('/with this SQL: (.+)\./', (string) preg_replace('/\s+/', ' ', Artisan::output()), $sql);

    DB::statement($sql[1] ?? '');
    expect(Artisan::call('openbalans:install'))->toBe(0);
});

it('marks a suspended owner, and stops when the account changed after the look', function (): void {
    DB::table('memberships')->where('user_id', $this->anna->id)->update(['suspended_at' => '2026-12-19 12:00:00']);
    SecurityEvent::created(function (SecurityEvent $event): void {
        if ($event->action === 'administrations.preview_owner') {
            DB::table('people')->where('id', $this->cas->id)->update(['email' => 'other@example.org']);
            DB::table('people')->where('id', $this->bram->id)->update(['email' => 'cas@example.org']);
        }
    });

    $this->artisan('openbalans:assign-owner', ['administration' => $this->a->id, 'email' => 'cas@example.org', '--reason' => 'Invented', '--force' => true])
        ->expectsOutputToContain("Anna (number {$this->anna->id}, suspended)")->expectsOutputToContain('other_user')->assertFailed()->run();

    expect($this->storedRole($this->bram))->toBe('bookkeeper')->and($this->storedRole($this->cas))->toBe('preparer');
});

it('makes a recovery link after a yes, and shows whose account it is', function (string $answer): void {
    $this->cas->forceFill(['invited_by' => $this->anna->id])->save();
    $command = $this->artisan('openbalans:recover', ['email' => 'cas@example.org', '--reason' => 'Lost the phone']);
    $command->expectsOutputToContain("Cas (number {$this->cas->id}), account made on ".date('Y-m-d'))
        ->expectsOutputToContain("invited by Anna (number {$this->anna->id})")->expectsConfirmation('Make a recovery link for Cas?', $answer);
    ($answer === 'yes' ? $command->assertSuccessful() : $command->assertFailed())->run();

    expect(DB::table('invitations')->where('purpose', 'recovery')->where('user_id', $this->cas->id)->count())->toBe($answer === 'yes' ? 1 : 0)
        ->and($this->securityLog()->pluck('reason', 'action')->all())->toBe(['users.preview_recovery' => null, ...$answer === 'yes' ? ['users.start_recovery' => 'Lost the phone'] : []]);
})->with(['yes', 'no']);

it('prints a recovery link with the token after the #', function (): void {
    expect(Artisan::call('openbalans:recover', ['email' => 'cas@example.org', '--reason' => 'Invented', '--force' => true, '--no-interaction' => true]))->toBe(0);
    preg_match('~https://books\.example\.org/recover#([0-9a-f]{64})~', Artisan::output(), $link);

    expect(app(RecoveryLinks::class)->open($link[1] ?? '')->user_id)->toBe($this->cas->id);
});

it('says why it made no recovery link', function (array $arguments, string $message): void {
    $this->bram->forceFill(['blocked_at' => now()])->save();
    $exitCode = Artisan::call('openbalans:recover', ['email' => 'cas@example.org', '--reason' => 'Invented', '--force' => true, '--no-interaction' => true, ...$arguments]);

    expect($exitCode)->toBe(1)->and(Artisan::output())->toContain($message)->and(DB::table('invitations')->count())->toBe(0);
})->with([
    'no reason' => [['--reason' => null], 'reason: required'], 'nobody' => [['email' => 'nobody@example.org'], 'not_found'],
    'blocked' => [['email' => 'bram@example.org'], 'user_blocked'], 'not confirmed' => [['--force' => false], '--force'],
]);

it('checks the server first', function (array $config, string $message): void {
    GrantedRight::query()->delete();
    config($config);

    $this->artisan('openbalans:install')->expectsOutputToContain($message)->assertFailed();
    expect(DB::table('invitations')->count())->toBe(0);
})->with([
    'no key' => [['app.key' => ''], 'APP_KEY'],
    'no host name' => [['app.url' => 'books'], 'APP_URL'],
    'not encrypted' => [['app.url' => 'http://books.example.org'], 'https'],
]);

it('accepts an installation without encryption on the own computer, and warns for an IP address', function (string $url, ?string $warning): void {
    GrantedRight::query()->delete();
    config(['app.url' => $url]);
    $command = $this->artisan('openbalans:install');

    ($warning === null ? $command->doesntExpectOutputToContain('IP address') : $command->expectsOutputToContain($warning))->assertSuccessful();
})->with([
    'own computer' => ['http://localhost:8000', null],
    'IP address' => ['https://192.0.2.1', 'IP address'],
]);

it('says what to do when the tables are missing, without details of the database', function (): void {
    $default = config('database.default');
    // An empty database of its own, because an error would end the transaction of this test on PostgreSQL.
    config(['database.connections.empty' => ['driver' => 'sqlite', 'database' => ':memory:'], 'database.default' => 'empty']);

    try {
        $this->artisan('openbalans:install')->expectsOutputToContain('php artisan migrate')->assertFailed();
    } finally {
        config(['database.default' => $default]);
    }
});

it('says which other refusal stopped the installation', function (): void {
    $this->grant();

    $this->artisan('openbalans:install')->expectsOutputToContain('forbidden')->assertFailed();
});

it('shows what will happen, and assigns an owner only after a yes', function (string $answer, string $role): void {
    $command = $this->artisan('openbalans:assign-owner', ['administration' => $this->a->id, 'email' => 'cas@example.org', '--reason' => 'Owner passed away']);
    $command->expectsOutputToContain('Bakkerij A')
        ->expectsOutputToContain("Cas (number {$this->cas->id}), account made on ".date('Y-m-d'))
        ->expectsOutputToContain("Anna (number {$this->anna->id})")
        ->expectsConfirmation('Make Cas an owner?', $answer);
    $answer === 'yes' ? $command->assertSuccessful() : $command->assertFailed();
    $command->run();

    expect($this->storedRole($this->cas))->toBe($role)
        ->and($this->securityLog()->pluck('action')->all())->toBe($answer === 'yes' ? ['administrations.preview_owner', 'administrations.assign_owner'] : ['administrations.preview_owner']);
})->with([['yes', 'owner'], ['no', 'preparer']]);

it('shows who invited the new owner, because nobody checked the address', function (?string $inviter, string $shown): void {
    $this->cas->forceFill(['invited_by' => $inviter === null ? null : $this->anna->id])->save();

    $this->artisan('openbalans:assign-owner', ['administration' => $this->a->id, 'email' => 'cas@example.org', '--reason' => 'Invented'])
        ->expectsOutputToContain(str_replace('{anna}', (string) $this->anna->id, $shown))
        ->expectsOutputToContain('Nobody checked that the address belongs to this person')
        ->expectsConfirmation('Make Cas an owner?', 'no')->assertFailed()->run();
})->with([['Anna', 'invited by Anna (number {anna})'], [null, 'not invited by anybody']]);

it('asks for the address and the reason when they are left out', function (): void {
    $this->artisan('openbalans:assign-owner', ['administration' => $this->a->id])
        ->expectsQuestion('Address of the account', 'cas@example.org')
        ->expectsQuestion('Reason, for the security log', 'Owner passed away')
        ->expectsConfirmation('Make Cas an owner?', 'yes')
        ->assertSuccessful()->run();

    expect($this->storedRole($this->cas))->toBe('owner')->and($this->securityLog()->last()->reason)->toBe('Owner passed away');
});

it('assigns an owner without a terminal only when told to', function (array $flag, string $role): void {
    $exitCode = Artisan::call('openbalans:assign-owner', ['administration' => $this->a->id, 'email' => 'cas@example.org', '--reason' => 'Invented', '--no-interaction' => true, ...$flag]);

    expect($exitCode === 0)->toBe($role === 'owner')->and($this->storedRole($this->cas))->toBe($role)
        ->and(str_contains(Artisan::output(), '--force'))->toBe($role !== 'owner');
})->with(['with the flag' => [['--force' => true], 'owner'], 'without' => [[], 'preparer']]);

it('says why it did not assign an owner', function (array $arguments, string $message): void {
    $exitCode = Artisan::call('openbalans:assign-owner', ['administration' => $this->a->id, 'email' => 'cas@example.org', '--reason' => 'Invented', '--force' => true, '--no-interaction' => true, ...$arguments]);

    expect($exitCode)->toBe(1)->and(Artisan::output())->toContain($message)->and($this->storedRole($this->cas))->toBe('preparer');
})->with([
    'no reason' => [['--reason' => null], 'reason: required'],
    'no address' => [['email' => null], 'email: required'],
    'no number' => [['administration' => 'A'], 'administration: wrong_type'],
    'nobody' => [['email' => 'nobody@example.org'], 'not_found'],
]);

it('shows an address without the name and password in it (SEC-12)', function (string $setting, string $key, string $value, string $shown): void {
    $key = str_replace('*', (string) config('database.default'), $key);
    $previous = config($key);
    config([$key => $value]);
    $settings = collect(app(Settings::class)->all())->keyBy('name');
    config([$key => $previous]);

    expect($settings[$setting]->value)->toBe($shown);
})->with([
    'APP_URL' => ['APP_URL', 'app.url', 'https://anna:inv@nted@books.example.org:8443/x', 'https://books.example.org:8443/x'],
    'DB_HOST' => ['DB_HOST', 'database.connections.*.host', 'anna:invented@db.example.org', 'db.example.org'],
    'REDIS_HOST' => ['REDIS_HOST', 'database.redis.default.host', 'tls://:inv/ented@redis.example.org', 'tls://redis.example.org'],
    'MAIL_HOST' => ['MAIL_HOST', 'mail.mailers.smtp.host', 'anna@mail.example.org', 'mail.example.org'],
    'nothing to hide' => ['MAIL_HOST', 'mail.mailers.smtp.host', '192.0.2.1', '192.0.2.1'],
]);

it('shows every setting of the environment, and of a secret only whether it is set (HOST-2, SEC-12)', function (): void {
    $default = config('database.default');
    config(["database.connections.{$default}.password" => 'invented-secret', 'mail.mailers.smtp.password' => null, 'app.debug' => true, 'mail.mailers.smtp.username' => 'invented-name']);

    $settings = collect($this->askOutside($this->eva, ViewSettings::class)->settings)->keyBy('name');
    preg_match_all('/^(?:# )?([A-Z][A-Z_]+)=/m', (string) file_get_contents(base_path('.env.example')), $names);
    // Only for the development server and the build.
    $names = array_diff($names[1], ['PHP_CLI_SERVER_WORKERS', 'VITE_APP_NAME']);

    expect(array_diff($names, $settings->keys()->all()))->toBe([])
        ->and($settings['DB_PASSWORD'])->toEqual(new SettingOutput('DB_PASSWORD', null, true, true))
        ->and($settings['MAIL_PASSWORD'])->toEqual(new SettingOutput('MAIL_PASSWORD', null, true, false))
        ->and($settings['MAIL_USERNAME'])->toEqual(new SettingOutput('MAIL_USERNAME', null, true, true))
        ->and($settings['APP_URL'])->toEqual(new SettingOutput('APP_URL', 'https://books.example.org', false, true))
        ->and($settings['APP_DEBUG']->value)->toBe('true')
        ->and($settings['HSTS_MAX_AGE']->value)->toBe('31536000')
        ->and(json_encode($settings))->not->toContain('invented-secret')->not->toContain('invented-name')->not->toContain('aW52ZW50ZWQ');
});

it('warns when the login of the database ignores row-level security (ADR-0020)', function (): void {
    GrantedRight::query()->delete();
    $ignores = DB::getDriverName() === 'pgsql' && (bool) DB::scalar('select rolsuper or rolbypassrls from pg_roles where rolname = current_user');
    $command = $this->artisan('openbalans:install');

    ($ignores ? $command->expectsOutputToContain('row-level security') : $command->doesntExpectOutputToContain('row-level security'))->assertSuccessful();
});

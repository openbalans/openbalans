<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Invitations\AcceptAsNew;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Invitations\StartAppForLink;
use Openbalans\Platform\Actions\Invitations\StartAppOutcome;
use Openbalans\Platform\Actions\SignIns\AppQuestion;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\PasswordPolicy;
use Openbalans\Platform\SignIns\Totp;
use Openbalans\Platform\SignIns\Visitor;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\SignIns\AcceptsInvitations;

pest()->use(AcceptsInvitations::class);

beforeEach(function (): void {
    $this->setUpInvitations();
    $this->token = $this->link();
    $this->start = fn (array $input = []): StartAppOutcome => $this->askOutside($this->guest(), StartAppForLink::class, ['token' => $this->token, 'name' => 'Frits', 'email' => self::FRITS, 'password' => self::PASSWORD, ...$input]);
    $this->failures = fn (): int => count(json_decode((string) DB::table('sign_in_brakes')->where('id', 'like', 'ip:link:%')->value('failures'), true));
    $this->expectMistake = function (array $input, array $fields, int $failures = 0): void {
        expect($this->accept($input)->failure)->toEqual(new LinkFailure(LinkFailure::INVALID_INPUT, null, $fields))
            ->and(($this->failures)())->toBe($failures)
            ->and(DB::table('users')->where('email', self::FRITS)->exists())->toBeFalse()->and(DB::table('invitations')->value('used_at'))->toBeNull();
    };
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    Event::listen(JobProcessing::class, fn () => $this->visit());
    SameEverywhere::prove(
        StartAppForLink::class, ['token' => $this->token, 'name' => 'Frits', 'email' => self::FRITS, 'password' => self::PASSWORD],
        new StartAppOutcome(new AppQuestion('', '', ''), null), generated: ['app'], isLogged: false,
    );
});

it('gives a new secret for an app, for this link only', function (): void {
    $app = ($this->start)()->app;

    expect(Totp::isSecret($app->secret))->toBeTrue()->and(($this->start)()->app->secret)->not->toBe($app->secret)
        ->and($app->url)->toBe('otpauth://totp/'.rawurlencode((string) config('app.name')).":frits%40example.org?secret={$app->secret}&issuer=".rawurlencode((string) config('app.name')).'&algorithm=SHA1&digits=6&period=30')
        ->and($app->sealedSecret)->not->toContain($app->secret)
        ->and(DB::table('security_log')->where('action', 'invitations.start_app')->count())->toBe(0);
});

it('says so before the app step when the password is too weak', function (): void {
    expect(($this->start)(['password' => 'short'])->failure)->toEqual(new LinkFailure(LinkFailure::INVALID_INPUT, null, ['password' => PasswordPolicy::TOO_SHORT]))
        ->and(($this->start)(['token' => 'made up', 'password' => 'short'])->failure->code)->toBe(LinkFailure::INVALID_LINK)
        ->and(($this->start)(['email' => 'bram@example.org'])->failure->code)->toBe(LinkFailure::INVALID_LINK)
        ->and(($this->failures)())->toBe(2);
});

it('reports a mistake at its field, and does not use the link up', function (array $change, array $fields): void {
    ($this->expectMistake)([...$this->withApp($this->token), ...$change], $fields);
})->with([
    'short password' => [['password' => 'fourteen chars'], ['password' => PasswordPolicy::TOO_SHORT]],
    'own name' => [['name' => 'Frits van den Berg', 'password' => 'fritsvandenberg'], ['password' => PasswordPolicy::FORBIDDEN_WORD]],
    'made-up secret' => [['appSecret' => 'made up'], ['appSecret' => 'expired']],
    'a passkey too' => [['passkey' => '{}'], ['passkey' => 'choose_one']],
]);

it('reports an email address that is none', function (): void {
    $token = $this->link('install');
    DB::table('invitations')->where('email', self::FRITS)->delete();

    ($this->expectMistake)([...$this->withApp($token), 'email' => 'nobody'], ['email' => 'invalid']);
});

it('wants one complete method', function (array $input, array $fields): void {
    ($this->expectMistake)(['token' => $this->token, 'name' => 'Frits', 'email' => self::FRITS, ...$input], $fields);
})->with([
    'nothing' => [[], ['password' => 'required', 'appSecret' => 'required', 'code' => 'required']],
    'only a password' => [['password' => 'invented horse staple', 'code' => ''], ['appSecret' => 'required', 'code' => 'required']],
    'only an app' => [['appSecret' => 'x', 'code' => '000000', 'password' => null], ['password' => 'required']],
]);

it('counts a wrong code for the brake, and takes a right one after that', function (): void {
    $input = $this->withApp($this->token);
    ($this->expectMistake)([...$input, 'code' => '000000'], ['code' => 'invalid'], failures: 1);

    expect($this->securityLog()->last()->outcome)->toBe('wrong_code')->and($this->accept($input)->signIn)->not->toBeNull();
});

it('takes a secret for an hour, and only with the link it was made for', function (): void {
    $other = $this->link('user');
    $input = $this->withApp($this->token);
    expect($this->accept([...$this->withApp($other), 'appSecret' => $input['appSecret'], 'code' => $input['code']])->failure->fields)->toBe(['appSecret' => 'expired']);

    $secret = json_decode(Crypt::decryptString($input['appSecret']), true)['secret'];
    $this->travel(60 * 60 - 1)->seconds();
    $code = $this->code(secret: $secret);
    $this->travel(1)->seconds();
    ($this->expectMistake)([...$input, 'code' => $code], ['appSecret' => 'expired']);

    $this->travel(-1)->seconds();
    expect($this->accept([...$input, 'code' => $code])->failure)->toBeNull();
});

it('takes nothing else that this server encrypted as a secret', function (string $text): void {
    ($this->expectMistake)([...$this->withApp($this->token), 'appSecret' => Crypt::encryptString($text)], ['appSecret' => 'expired']);
})->with(['a stored secret' => ['GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'], 'other JSON' => ['{"secret":"GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"}'], 'a list' => ['[1]']]);

it('keeps spaces around a new password, also over HTTP (example 21)', function (): void {
    $password = '  invented horses  ';
    $input = $this->withApp($this->token, password: $password);
    Route::middleware('web')->post('/fixture/accept', fn (Request $request): string => app(Entrance::class)->enterInstallation(
        EntryPoint::Screen, app(Visitor::class)->requester(), fn (): string => app(Runner::class)->run(AcceptAsNew::class, $request->except('_token'))->failure->code ?? 'accepted',
    ));
    expect($this->post('https://localhost/fixture/accept', $input)->assertOk()->getContent())->toBe('accepted');

    $hash = $this->stored(User::query()->where('email', self::FRITS)->sole())->password;
    expect(Hash::check($password, $hash))->toBeTrue()->and(Hash::check(trim($password), $hash))->toBeFalse();
});

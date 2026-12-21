<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutExceptionHandling;

/** @param TestResponse<Response> $response */
function nonceOf(TestResponse $response): string
{
    preg_match("/script-src 'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $matches);

    return $matches[1] ?? '';
}

/** @param TestResponse<Response> $response */
function expectSecurityHeaders(TestResponse $response): void
{
    $nonce = nonceOf($response);

    expect($nonce)->toMatch('/^[A-Za-z0-9]{40}$/');

    $response
        ->assertHeader('Content-Security-Policy', "default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'; img-src 'self'; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'")
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin');
}

it('sends the security headers with a page (SEC-6)', function (): void {
    Route::get('/fixture', fn (): string => '<p>Page</p>');

    expectSecurityHeaders(get('/fixture')->assertOk());
});

it('sends the security headers with an error page without inline code (SEC-6)', function (string $path, int $status): void {
    config(['app.debug' => false]);
    Route::get('/broken', fn (): never => throw new RuntimeException('Broken'));

    $response = get($path)->assertStatus($status);

    expectSecurityHeaders($response);
    expect($response->getContent())->toContain((string) $status)->not->toMatch('/<style|<script|\sstyle=|\son\w+=/i');
})->with([['/missing', 404], ['/broken', 500]]);

it('leaves JSON intact', function (): void {
    Route::get('/json', fn (): array => ['amount' => 123456]);

    expectSecurityHeaders(getJson('/json')->assertExactJson(['amount' => 123456])->assertHeader('Content-Type', 'application/json'));
    expectSecurityHeaders(getJson('/missing')->assertNotFound()->assertJsonStructure(['message']));
});

it('uses a new nonce for every request (SEC-6)', function (): void {
    Route::get('/fixture', fn (): string => '');

    expect(nonceOf(get('/fixture')))->not->toBe(nonceOf(get('/fixture')));
});

it('gives the Vite tags the nonce of the response (SEC-6)', function (): void {
    $hotFile = storage_path('framework/testing/vite-hot');
    file_put_contents($hotFile, 'http://vite.test');
    Vite::useHotFile($hotFile);
    Route::get('/fixture', fn (): string => Vite::__invoke(['resources/css/app.css', 'resources/js/app.js'])->toHtml());

    $response = get('/fixture');
    unlink($hotFile);

    preg_match_all('/<(?:script|link)[^>]*>/', (string) $response->getContent(), $tags);

    expect($tags[0])->toHaveCount(3)->each->toContain('nonce="'.nonceOf($response).'"');
});

it('sends the security headers during maintenance (SEC-6)', function (): void {
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app()->maintenanceMode()->activate(['status' => 503]);

    expectSecurityHeaders(get('/up')->assertServiceUnavailable());
});

it('sends the security headers with a streamed download (SEC-6)', function (): void {
    Route::get('/download', fn (): StreamedResponse => response()->streamDownload(function (): void {
        echo 'a;b';
    }, 'export.csv'));

    $response = get('/download')->assertDownload('export.csv')->assertStreamedContent('a;b');

    expectSecurityHeaders($response);
});

it('adds to a policy that the response already has (SEC-6)', function (): void {
    Route::get('/fixture', fn (): Response => response('', headers: ['Content-Security-Policy' => 'sandbox']));

    $policies = get('/fixture')->headers->all('Content-Security-Policy');

    expect($policies)->toHaveCount(2)
        ->and($policies[0])->toBe('sandbox')
        ->and($policies[1])->toStartWith("default-src 'none'; script-src 'nonce-");
});

it('asks for HTTPS only on an HTTPS request', function (): void {
    config(['openbalans.hsts_max_age' => '31536000']);

    get('https://localhost/up')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    get('http://localhost/up')->assertHeaderMissing('Strict-Transport-Security');
});

it('sends the configured maximum age, and zero to withdraw it', function (int|string $seconds): void {
    config(['openbalans.hsts_max_age' => $seconds]);

    get('https://localhost/up')->assertHeader('Strict-Transport-Security', "max-age={$seconds}");
})->with([300, 0, '300', '0']);

it('refuses an invalid maximum age before the request does anything', function (mixed $value): void {
    $handled = false;
    Route::get('/handled', function () use (&$handled): void {
        $handled = true;
    });
    config(['openbalans.hsts_max_age' => $value]);
    withoutExceptionHandling();

    expect(fn (): TestResponse => get('http://localhost/handled'))->toThrow(InvalidArgumentException::class, 'HSTS_MAX_AGE')
        ->and($handled)->toBeFalse();
})->with(['1 year', '-1', '1.5', '', true, false, null]);

it('shows error pages in the language of the page', function (string $locale, string $text): void {
    app()->setLocale($locale);

    get('/missing')->assertNotFound()
        ->assertSee('<html lang="'.$locale.'">', false)
        ->assertSee("<p>{$text}</p>", false);
})->with([['nl', 'Niet gevonden'], ['en', 'Not Found']]);

it('translates the text of every error page into Dutch', function (): void {
    $views = (array) glob(base_path('vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/views/[45]*.php'));
    preg_match_all("/'([A-Z][^']+)'/", implode('', array_map(file_get_contents(...), $views)), $texts);

    $missing = array_filter(array_unique($texts[1]), fn (string $text): bool => ! Lang::hasForLocale($text, 'nl'));

    expect($views)->toHaveCount(8)->and($missing)->toBe([]);
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;

use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/** @return list<string> */
function routesIn(string $environment): array
{
    $output = Process::path(base_path())
        ->env(['APP_ENV' => $environment])
        ->run([PHP_BINARY, 'artisan', 'route:list', '--json'])
        ->throw()
        ->output();

    return array_column((array) json_decode($output, true), 'uri');
}

it('has the trial page in local and testing environments only (DS-0)', function (): void {
    expect(routesIn('production'))->toContain('up')->not->toContain('trial/scripts')
        ->and(routesIn('staging'))->not->toContain('trial/scripts')
        ->and(routesIn('local'))->toContain('trial/scripts')
        ->and(routesIn('testing'))->toContain('trial/scripts');
});

it('parses the amount on the server', function (mixed $amount, int $status, string $result): void {
    withoutVite();

    post('/trial/scripts', ['amount' => $amount], ['HX-Request' => 'true'])
        ->assertStatus($status)
        ->assertSee('<output id="cents">'.$result.'</output>', false)
        ->assertDontSee('<html', false);
})->with([
    'Dutch notation' => ['1.234,56', 200, '123456'],
    'plain decimal' => ['1234.56', 200, '123456'],
    'not an amount' => ['"><script>', 422, 'invalid'],
    'a list' => [['1'], 422, 'invalid'],
]);

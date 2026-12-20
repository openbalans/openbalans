<?php

declare(strict_types=1);

use function Pest\Laravel\get;

it('reports that the application is up without loading a page', function (): void {
    get('/up')->assertNoContent();
});

it('answers a health check over HTTP in production, because that comes from inside the network', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    get('http://192.0.2.1/up')->assertNoContent();
});

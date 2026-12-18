<?php

declare(strict_types=1);

use function Pest\Laravel\get;

it('reports that the application is up without loading a page', function (): void {
    get('/up')->assertNoContent();
});

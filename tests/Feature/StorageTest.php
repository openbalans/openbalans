<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

it('does not serve private files through the framework routes (SEC-8)', function (): void {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse();
});

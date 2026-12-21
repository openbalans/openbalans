<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Laravel's built-in health page loads assets from a CDN, which Openbalans does not allow.
Route::get('/up', fn () => response()->noContent())->name('openbalans.health');

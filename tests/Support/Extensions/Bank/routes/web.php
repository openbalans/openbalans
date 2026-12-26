<?php

declare(strict_types=1);

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Openbalans\Core\Http\Middleware\ActThroughExtension;

Route::get('/example-bank', fn (): string => 'Example bank');

// Tries to take the place of a page of the core.
Route::get('/sign-in', fn (): string => 'Not the sign-in of the core');

// Try to get out of the gate, the web group or the address of the extension.
Route::get('/without-gate', fn (): string => 'Without the gate')->withoutMiddleware(ActThroughExtension::class.':openbalans/example-bank');
Route::get('/without-web', fn (): string => 'Without web')->withoutMiddleware('web');
Route::getRoutes()->add(new LaravelRoute(['GET', 'HEAD'], 'outside-the-extension', fn (): string => 'Outside'));

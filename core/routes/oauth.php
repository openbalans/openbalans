<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Openbalans\Core\Http\Controllers\AuthorizeController;
use Openbalans\Core\Http\Controllers\OAuthController;

// For the clients of agents, without a session, so without cookies or a CSRF token (ADR-0021).
Route::middleware('openbalans-stateless')->controller(OAuthController::class)->group(function (): void {
    Route::get('/.well-known/oauth-authorization-server', 'authorizationServer')->name('oauth.metadata');
    Route::get('/.well-known/oauth-protected-resource/extensions/{extension}', 'protectedResource')->where('extension', '[a-z0-9][a-z0-9_.-]*')->name('oauth.resource');
    Route::post('/oauth/register', 'register')->middleware('throttle:oauth-register')->name('oauth.register');
    Route::post('/oauth/token', 'token')->middleware('throttle:oauth-token')->name('oauth.token');
});

// Where the person signs in and decides.
Route::middleware('web')->controller(AuthorizeController::class)->group(function (): void {
    Route::get('/oauth/authorize', 'show')->name('oauth.authorize');
    Route::post('/oauth/authorize', 'decide');
});

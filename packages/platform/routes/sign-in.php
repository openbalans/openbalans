<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Openbalans\Platform\Http\Controllers\SignInController;

Route::middleware('web')->controller(SignInController::class)->group(function (): void {
    Route::get('/', 'home')->name('home');
    Route::get('/sign-in', 'showPasskey')->name('sign_in');
    Route::post('/sign-in/passkey/start', 'startPasskey')->name('sign_in.passkey.start');
    Route::post('/sign-in/passkey', 'withPasskey')->name('sign_in.passkey');
    Route::get('/sign-in/password', 'showPassword')->name('sign_in.password');
    Route::post('/sign-in/password', 'withPassword');
    Route::post('/sign-out', 'signOut')->name('sign_out');
});

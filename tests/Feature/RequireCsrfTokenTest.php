<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Openbalans\Core\Http\Middleware\RequireCsrfToken;

use function Pest\Laravel\post;
use function Pest\Laravel\withSession;

it('always asks for the token on a write request', function (): void {
    Route::post('/fixture', fn (): string => '')->middleware('web');
    // Laravel skips the check in the testing environment.
    app()->detectEnvironment(fn (): string => 'local');
    withSession(['_token' => 'secret']);

    post('/fixture', headers: ['Sec-Fetch-Site' => 'same-origin'])->assertStatus(419);
    post('/fixture', headers: ['X-CSRF-TOKEN' => 'other'])->assertStatus(419);
    post('/fixture', headers: ['X-CSRF-TOKEN' => 'secret'])->assertOk();
});

it('lets an application make exceptions for its own routes only (SEC-6)', function (): void {
    RequireCsrfToken::except('*');
    Route::post('/fixture', fn (): string => '')->middleware('web');
    app()->detectEnvironment(fn (): string => 'local');

    post('/fixture')->assertOk();
    post('/sign-out')->assertStatus(419);
});

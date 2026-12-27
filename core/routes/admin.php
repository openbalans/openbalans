<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Openbalans\Core\Http\Controllers\AdminController;

Route::middleware('web')->controller(AdminController::class)->prefix('/admin')->where(['vendor' => '[a-z0-9][a-z0-9_.-]*', 'name' => '[a-z0-9][a-z0-9_.-]*'])->group(function (): void {
    Route::get('/', 'overview')->name('admin');
    Route::get('/extensions/{vendor}/{name}', 'showExtension')->name('admin.extension');
    Route::post('/extensions/{vendor}/{name}', 'enableExtension')->name('admin.extension.enable');
});

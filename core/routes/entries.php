<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Openbalans\Core\Ledger\Http\EntriesController;

// At most 18 digits, so the number of an administration always fits an integer.
Route::middleware('web')->controller(EntriesController::class)->prefix('/administrations/{administration}/entries')
    ->where(['administration' => '[1-9][0-9]{0,17}', 'entry' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'])->group(function (): void {
        Route::get('/', 'index')->name('entries');
        Route::get('/{entry}', 'show')->name('entries.show');
        Route::middleware('throttle:entries')->group(function (): void {
            Route::post('/{entry}/post', 'post')->name('entries.post');
            Route::post('/{entry}/delete', 'delete')->name('entries.delete');
        });
    });

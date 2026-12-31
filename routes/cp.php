<?php

use Illuminate\Support\Facades\Route;
use MauricioDulce\PeakCache\Http\Controllers\DiagnosticsController;
use MauricioDulce\PeakCache\Permissions;

// Craft only asks these routes for `accessCp`.
Route::prefix('craftcms-peak-cache')
    ->name('craftcms-peak-cache.')
    ->middleware('can:accessPlugin-craftcms-peak-cache')
    ->controller(DiagnosticsController::class)
    ->group(function (): void {
        Route::get('/', 'overview')->name('index');

        Route::middleware('can:'.Permissions::VIEW)->group(function (): void {
            Route::get('pages', 'pages')->name('pages');
            Route::post('pages/data', 'data')->name('pages.data');
            Route::get('pages/{id}', 'page')->whereNumber('id')->name('pages.show');
            Route::get('tags', 'tags')->name('tags');
            Route::get('parameters', 'params')->name('params');
            Route::get('rules', 'rules')->name('rules');
        });
    });

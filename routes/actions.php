<?php

use CraftCms\Cms\Http\Middleware\RequireCpRequest;
use Illuminate\Support\Facades\Route;
use MauricioDulce\PeakCache\Http\Controllers\CacheController;
use MauricioDulce\PeakCache\Permissions;

// Craft also registers this file under the site's action prefix, which guests can reach.
Route::middleware(['auth', 'can:accessCp', RequireCpRequest::class])
    ->controller(CacheController::class)
    ->group(function (): void {
        Route::middleware('can:'.Permissions::REFRESH)->group(function (): void {
            Route::post('refresh', 'refresh');
            Route::post('refresh-page', 'refreshPage');
            Route::post('refresh-expired', 'refreshExpired');
            Route::post('refresh-urls', 'refreshUrls');
            Route::post('refresh-tags', 'refreshTags');
        });

        Route::post('generate', 'generate')->middleware('can:'.Permissions::GENERATE);

        Route::middleware('can:'.Permissions::CLEAR)->group(function (): void {
            Route::post('clear', 'clear');
            Route::post('flush', 'flush');
        });

        Route::middleware('can:'.Permissions::PURGE)->group(function (): void {
            Route::post('purge', 'purge');
            Route::post('test-purger', 'testPurger');
        });
    });

<?php

use CraftCms\Cms\Http\Middleware\AddLogContext;
use CraftCms\Cms\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use MauricioDulce\PeakCache\Http\Controllers\ApiController;
use MauricioDulce\PeakCache\Http\Controllers\DynamicPartsController;

Route::prefix('peak-cache')->name('craftcms-peak-cache.')->group(function (): void {
    // A part that does not use the session leaves the visitor without cookies, so the next pages still come from the cache.
    Route::withLazySession()->middleware('throttle:120,1')->controller(DynamicPartsController::class)->group(function (): void {
        Route::get('token', 'token')->name('token');
        Route::get('include', 'include')->name('include');
    });

    Route::withLazySession()
        ->middleware('throttle:30,1')
        ->withoutMiddleware([PreventRequestForgery::class, Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, AddLogContext::class])
        ->controller(ApiController::class)
        ->group(function (): void {
            Route::post('api/refresh', 'refresh')->name('api.refresh');
            Route::post('api/clear', 'clear')->name('api.clear');
        });
});

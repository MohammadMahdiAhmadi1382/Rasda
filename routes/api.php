<?php
use Illuminate\Support\Facades\Route;
use Velox\Rasda\{AdminController, CollectController};

Route::get('rasda/tracker.js', fn () => response()->file(__DIR__.'/../resources/tracker.js',
    ['Content-Type' => 'application/javascript', 'Cache-Control' => 'public, max-age=3600']));

Route::prefix('api/rasda/v1')->group(function () {
    Route::middleware(['api', 'throttle:300,1'])->group(function () {
        Route::post('collect', [CollectController::class, 'browser']);
        Route::post('server/purchase', [CollectController::class, 'purchase']);
    });
    Route::middleware(config('rasda.admin_middleware'))->group(function () {
        Route::get('me', [AdminController::class, 'me']);
        Route::get('sites', [AdminController::class, 'sites']);
        Route::post('sites', [AdminController::class, 'createSite']);
        Route::get('sites/{site}/credentials', [AdminController::class, 'credentials'])->whereNumber('site');
        Route::get('sites/{site}/report', [AdminController::class, 'report'])->whereNumber('site');
    });
});

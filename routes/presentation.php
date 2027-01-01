<?php

use App\Presentation\BundleController;
use App\Presentation\ServiceEditController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/api/presentation/services', [BundleController::class, 'index'])
    ->name('presentation.services');

Route::get('/api/presentation/services/{service}/bundle', [BundleController::class, 'show'])
    ->name('presentation.bundle');

Route::get('/api/presentation/media/{media}', [BundleController::class, 'media'])
    ->name('presentation.media');

// Editing from the local presenter app. Protected by the write token, not by a browser session,
// so these are exempt from CSRF checks.
Route::withoutMiddleware([PreventRequestForgery::class])->group(function () {
    Route::get('/api/presentation/search', [ServiceEditController::class, 'search'])
        ->name('presentation.search');
    Route::get('/api/presentation/bible/check', [ServiceEditController::class, 'bibleCheck'])
        ->name('presentation.bible.check');
    Route::post('/api/presentation/services/{service}/items', [ServiceEditController::class, 'store'])
        ->name('presentation.items.store');
    Route::post('/api/presentation/services/{service}/items/{item}/move', [ServiceEditController::class, 'move'])
        ->whereNumber('item')->name('presentation.items.move');
    Route::delete('/api/presentation/services/{service}/items/{item}', [ServiceEditController::class, 'destroy'])
        ->whereNumber('item')->name('presentation.items.destroy');
});

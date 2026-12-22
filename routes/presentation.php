<?php

use App\Presentation\BundleController;
use Illuminate\Support\Facades\Route;

Route::get('/api/presentation/services', [BundleController::class, 'index'])
    ->name('presentation.services');

Route::get('/api/presentation/services/{service}/bundle', [BundleController::class, 'show'])
    ->name('presentation.bundle');

Route::get('/api/presentation/media/{media}', [BundleController::class, 'media'])
    ->name('presentation.media');
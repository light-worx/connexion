<?php

use App\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Route;
use Spatie\Honeypot\ProtectAgainstSpam;

Route::controller(BookingController::class)->prefix('book')->name('booking.')->group(function () {
    Route::get('/', 'book')->name('book');
    Route::get('/sign-in', 'signIn')->name('sign-in');
    Route::post('/sign-in', 'sendLink')->middleware(['throttle:5,1', ProtectAgainstSpam::class])->name('send-link');
    Route::get('/enter/{tenant}', 'enter')->middleware('signed')->name('enter');
    Route::post('/sign-out', 'signOut')->name('sign-out');
});
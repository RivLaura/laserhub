<?php

use App\Http\Controllers\ExperiencePhotoController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

Route::middleware('auth')
    ->get('/experience-photos/{photo}', ExperiencePhotoController::class)
    ->name('experience-photos.show');

require __DIR__.'/settings.php';

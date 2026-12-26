<?php

declare(strict_types=1);

use App\Http\Controllers\DesignSystemController;
use App\Http\Controllers\ThemeController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/reservar');
Route::view('/reservar', 'booking.form')->name('booking.form');
Route::view('/reserva/{token}', 'booking.show')->name('booking.show');
Route::post('/tema', ThemeController::class)->name('theme');

if (! app()->isProduction()) {
    Route::get('/design-system', DesignSystemController::class)->name('design-system');
}

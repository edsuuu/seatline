<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/reservar');
Route::view('/reservar', 'booking.form')->name('booking.form');
Route::view('/reserva/{token}', 'booking.show')->name('booking.show');

if (! app()->isProduction()) {
    Route::view('/prototipo/arrastar', 'prototype.table-drag')->name('prototype.table-drag');
}

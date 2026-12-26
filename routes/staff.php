<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('/entrar', 'staff.login')->middleware('guest')->name('login');
Route::view('/', 'staff.floor')->middleware('auth')->name('floor');

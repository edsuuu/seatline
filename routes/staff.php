<?php

declare(strict_types=1);

use App\Http\Controllers\LogoutController;
use Illuminate\Support\Facades\Route;

Route::view('/entrar', 'staff.login')->middleware('guest')->name('login');

Route::middleware('auth')->group(function (): void {
    Route::view('/', 'staff.floor')->name('floor');
    Route::view('/reservas', 'staff.reservations')->name('reservations');
    Route::view('/reservas/nova', 'staff.reservation-form')->name('reservations.create');
    Route::view('/relatorio', 'staff.report')->name('report');
    Route::view('/planta', 'staff.floor-editor')->middleware('can:manage-venue')->name('floor.edit');
    Route::post('/sair', LogoutController::class)->name('logout');
});

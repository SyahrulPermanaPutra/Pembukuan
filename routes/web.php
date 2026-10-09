<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\EntryController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:20,1');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// Karyawan outlet: hanya form isi. Tidak ada route untuk melihat riwayat.
Route::middleware(['auth', 'role:outlet'])->group(function () {
    Route::get('/input', [EntryController::class, 'create'])->name('input');
    Route::post('/input', [EntryController::class, 'store'])->middleware('throttle:30,1')->name('input.store');
});

// Admin memakai panel Filament di /admin (lihat README).

<?php

use App\Http\Controllers\Kasir\EntryController;
use Illuminate\Support\Facades\Route;

// Tablet outlet: hanya form isi. Tidak ada route untuk melihat riwayat.
Route::middleware(['auth:web', 'role:outlet'])->group(function () {
    Route::get('/input', [EntryController::class, 'create'])->name('input');
    Route::post('/input', [EntryController::class, 'store'])->middleware('throttle:kasir-input')->name('input.store');
});

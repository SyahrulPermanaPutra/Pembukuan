<?php

use App\Http\Controllers\Admin\AttendancePhotoController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PayslipPrintController;
use Illuminate\Support\Facades\Route;

/*
| Route bersama. Portal karyawan (rekap, jadwal, stok, absensi, slip) ada di routes/karyawan.php.
| Admin seluruh modul memakai panel Filament (config: ADMIN_PATH).
*/

// Arahkan ke halaman utama sesuai akun yang sedang login.
Route::get('/', HomeController::class)->name('home');

// Login akun username/password: admin / owner
Route::middleware('guest:web')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth:web')->name('logout');

// Foto bukti absen: hanya akun panel (admin / manajer).
Route::get('/absensi/foto/{attendance}', AttendancePhotoController::class)->middleware('auth:web')->name('attendances.photo');

// Slip gaji siap cetak (?from=&to=): admin, atau karyawan pemilik slip.
Route::get('/slip-gaji/{employee}', PayslipPrintController::class)->name('payslips.print');

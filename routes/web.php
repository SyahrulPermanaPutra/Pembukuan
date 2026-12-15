<?php

use App\Http\Controllers\Admin\AttendancePhotoController;
use App\Http\Controllers\Admin\StockLossPhotoController;
use App\Http\Controllers\Admin\SwitchPanelLineController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PayslipPrintController;
use App\Http\Controllers\WebsiteController;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Support\Facades\Route;

/*
| Route bersama. Portal karyawan (rekap, jadwal, stok, absensi, slip) ada di routes/karyawan.php.
| Admin seluruh modul memakai panel Filament (config: ADMIN_PATH).
*/

// Arahkan ke halaman utama sesuai akun yang sedang login (alamat utama: website publik).
Route::get('/', HomeController::class)->name('home');

// Foto lokasi outlet untuk website publik (boleh di-cache browser, beda dengan halaman data internal).
Route::get('/website/outlet/{outlet}/foto', [WebsiteController::class, 'outletPhoto'])
    ->withoutMiddleware(SecurityHeaders::class)
    ->name('website.outlet-photo');

// Login akun username/password: admin / owner
Route::middleware('guest:web')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth:web')->name('logout');

// Ganti lini bisnis aktif panel (dropdown lini di topbar panel).
Route::post('/panel/lini', SwitchPanelLineController::class)->middleware('auth:web')->name('panel-line.switch');

// Foto bukti absen: hanya akun panel (admin / manajer).
Route::get('/absensi/foto/{attendance}', AttendancePhotoController::class)->middleware('auth:web')->name('attendances.photo');

// Foto bukti laporan rusak/terbuang stasiun: hanya akun panel.
Route::get('/stok/foto-rusak/{stockLoss}', StockLossPhotoController::class)->middleware('auth:web')->name('stock-losses.photo');

// Slip gaji siap cetak (?from=&to=): admin, atau karyawan pemilik slip.
Route::get('/slip-gaji/{employee}', PayslipPrintController::class)->name('payslips.print');

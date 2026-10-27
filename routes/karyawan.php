<?php

use App\Http\Controllers\Auth\EmployeeLoginController;
use App\Http\Controllers\Karyawan\AttendanceController;
use App\Http\Controllers\Karyawan\KrsController;
use App\Http\Controllers\Karyawan\OutletController;
use App\Http\Controllers\Karyawan\PayslipController;
use App\Http\Controllers\Karyawan\PicScheduleController;
use App\Http\Controllers\Karyawan\ProfileController;
use App\Http\Controllers\Karyawan\RecapController;
use App\Http\Controllers\Karyawan\ScheduleController;
use App\Http\Controllers\Karyawan\ShiftChangeController;
use App\Http\Controllers\Karyawan\ShiftRequestController;
use App\Http\Controllers\Karyawan\StockController;
use App\Http\Controllers\Karyawan\StockCountController;
use App\Http\Controllers\Karyawan\StockTransferController;
use Illuminate\Support\Facades\Route;

/*
| Portal karyawan (login kode + PIN, guard "employee").
*/

Route::prefix('karyawan')->name('karyawan.')->group(function () {
    Route::middleware('guest:employee')->group(function () {
        Route::get('/login', [EmployeeLoginController::class, 'show'])->name('login');
        Route::post('/login', [EmployeeLoginController::class, 'login'])->middleware('throttle:karyawan-login')->name('login.attempt');
    });

    Route::middleware(['auth:employee', 'employee.active', 'throttle:karyawan'])->group(function () {
        Route::post('/logout', [EmployeeLoginController::class, 'logout'])->name('logout');

        // Request jadwal bulanan (halaman utama karyawan)
        Route::get('/', [ShiftRequestController::class, 'edit'])->name('home');
        Route::put('/request', [ShiftRequestController::class, 'update'])->middleware('throttle:shift-request')->name('requests.update');

        // Perubahan di luar jendela request: diajukan, lalu diputuskan admin/PIC
        Route::post('/pengajuan', [ShiftChangeController::class, 'store'])->middleware('throttle:shift-change')->name('changes.store');
        Route::delete('/pengajuan/{shiftChangeRequest}', [ShiftChangeController::class, 'destroy'])->name('changes.destroy');

        // Rekap pembukuan per shift dari HP karyawan
        Route::get('/rekap', [RecapController::class, 'create'])->name('recap.create');
        Route::post('/rekap', [RecapController::class, 'store'])->middleware('throttle:recap')->name('recap.store');

        // Absen masuk & pulang dari HP (posisi dicek terhadap radius outlet)
        Route::get('/absensi', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::post('/absensi', [AttendanceController::class, 'store'])->middleware('throttle:attendance')->name('attendance.store');
        Route::post('/absensi/{attendance}/batal', [AttendanceController::class, 'cancel'])->middleware('throttle:attendance')->name('attendance.cancel');

        Route::get('/jadwal', ScheduleController::class)->name('schedule');
        Route::get('/slip', [PayslipController::class, 'index'])->name('payslips');
        Route::get('/outlet', OutletController::class)->name('outlets');

        Route::get('/profil', [ProfileController::class, 'edit'])->name('profile');
        Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('/profil/pin', [ProfileController::class, 'requestPinChange'])->middleware('throttle:pin-change')->name('profile.pin');

        // Stok outlet: pemakaian harian, barang masuk, transfer antar outlet, opname mingguan
        Route::prefix('stok')->name('stock.')->group(function () {
            Route::get('/', [StockController::class, 'index'])->name('index');
            Route::get('/pemakaian', [StockController::class, 'create'])->defaults('type', 'usage')->name('usage');
            Route::post('/pemakaian', [StockController::class, 'store'])->defaults('type', 'usage')->middleware('throttle:stock')->name('usage.store');
            Route::get('/masuk', [StockController::class, 'create'])->defaults('type', 'in')->name('in');
            Route::post('/masuk', [StockController::class, 'store'])->defaults('type', 'in')->middleware('throttle:stock')->name('in.store');
            Route::delete('/catatan/{stockMovement}', [StockController::class, 'destroy'])->name('destroy');

            Route::get('/transfer', [StockTransferController::class, 'create'])->name('transfers');
            Route::post('/transfer', [StockTransferController::class, 'store'])->middleware('throttle:stock-transfer')->name('transfers.store');
            Route::post('/transfer/{stockTransfer}/terima', [StockTransferController::class, 'receive'])->name('transfers.receive');
            Route::post('/transfer/{stockTransfer}/batal', [StockTransferController::class, 'cancel'])->name('transfers.cancel');

            Route::get('/opname', [StockCountController::class, 'create'])->name('count');
            Route::post('/opname', [StockCountController::class, 'store'])->middleware('throttle:stock-count')->name('count.store');
        });

        Route::get('/krs', [KrsController::class, 'index'])->name('krs.index');
        Route::post('/krs', [KrsController::class, 'store'])->name('krs.store');
        Route::delete('/krs/{krsEntry}', [KrsController::class, 'destroy'])->name('krs.destroy');

        Route::middleware('employee.pic')->group(function () {
            Route::get('/tim', [PicScheduleController::class, 'show'])->name('pic.schedule');
            Route::get('/tim/export', [PicScheduleController::class, 'export'])->name('pic.export');
            Route::get('/tim/pengajuan', [ShiftChangeController::class, 'teamIndex'])->name('pic.changes');
            Route::post('/tim/pengajuan/{shiftChangeRequest}', [ShiftChangeController::class, 'decide'])->name('pic.changes.decide');
        });
    });
});

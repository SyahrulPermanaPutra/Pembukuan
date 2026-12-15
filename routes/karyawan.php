<?php

use App\Http\Controllers\Auth\EmployeeLoginController;
use App\Http\Controllers\Karyawan\AttendanceController;
use App\Http\Controllers\Karyawan\DashboardController;
use App\Http\Controllers\Karyawan\KrsController;
use App\Http\Controllers\Karyawan\OutletController;
use App\Http\Controllers\Karyawan\PayslipController;
use App\Http\Controllers\Karyawan\ProfileController;
use App\Http\Controllers\Karyawan\RecapController;
use App\Http\Controllers\Karyawan\ScheduleController;
use App\Http\Controllers\Karyawan\ShiftChangeController;
use App\Http\Controllers\Karyawan\ShiftRequestController;
use App\Http\Controllers\Karyawan\StockController;
use App\Http\Controllers\Karyawan\StockCountController;
use App\Http\Controllers\Karyawan\StockTransferController;
use App\Http\Controllers\Karyawan\SupplyController;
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

        // Beranda "Hari ini": shift hari ini, status absen & rekap, jadwal 7 hari, pengingat
        Route::get('/', DashboardController::class)->name('home');

        // Request jadwal bulanan
        Route::get('/request', [ShiftRequestController::class, 'edit'])->name('requests');
        Route::put('/request', [ShiftRequestController::class, 'update'])->middleware('throttle:shift-request')->name('requests.update');

        // Perubahan di luar jendela request: diajukan karyawan, diputuskan admin di panel
        Route::post('/pengajuan', [ShiftChangeController::class, 'store'])->middleware('throttle:shift-change')->name('changes.store');
        Route::delete('/pengajuan/{shiftChangeRequest}', [ShiftChangeController::class, 'destroy'])->name('changes.destroy');

        // Rekap pembukuan per shift dari HP karyawan
        Route::get('/rekap', [RecapController::class, 'create'])->name('recap.create');
        Route::get('/rekap/riwayat', [RecapController::class, 'history'])->name('recap.history');
        Route::get('/rekap/riwayat/{entry}', [RecapController::class, 'show'])->name('recap.show');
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

        // Stok outlet (PIC): barang masuk, atur stok (dilaporkan ke admin), riwayat, transfer antar outlet, opname mingguan. Pemakaian diisi di form rekap.
        Route::prefix('stok')->name('stock.')->group(function () {
            Route::get('/', [StockController::class, 'index'])->name('index');
            Route::get('/masuk', [StockController::class, 'create'])->defaults('type', 'in')->name('in');
            Route::post('/masuk', [StockController::class, 'store'])->defaults('type', 'in')->middleware('throttle:stock')->name('in.store');
            Route::get('/atur/{stockItem}', [StockController::class, 'edit'])->name('edit');
            Route::put('/atur/{stockItem}', [StockController::class, 'update'])->middleware('throttle:stock')->name('update');
            Route::get('/riwayat', [StockController::class, 'history'])->name('history');
            Route::delete('/catatan/{stockMovement}', [StockController::class, 'destroy'])->name('destroy');

            Route::get('/transfer', [StockTransferController::class, 'create'])->name('transfers');
            Route::post('/transfer', [StockTransferController::class, 'store'])->middleware('throttle:stock-transfer')->name('transfers.store');
            Route::post('/transfer/{stockTransfer}/terima', [StockTransferController::class, 'receive'])->name('transfers.receive');
            Route::post('/transfer/{stockTransfer}/batal', [StockTransferController::class, 'cancel'])->name('transfers.cancel');

            Route::get('/rekap-degan', [StockController::class, 'deganRecap'])->name('degan-recap');
            Route::get('/opname', [StockCountController::class, 'create'])->name('count');
            Route::post('/opname', [StockCountController::class, 'store'])->middleware('throttle:stock-count')->name('count.store');
        });

        // Barang stasiun (lini berstasiun: cafe/Rubana): permintaan ke gudang + lapor rusak/terbuang.
        Route::prefix('barang')->name('supply.')->group(function () {
            Route::get('/', [SupplyController::class, 'index'])->name('index');
            Route::get('/minta', [SupplyController::class, 'create'])->name('create');
            Route::post('/minta', [SupplyController::class, 'store'])->middleware('throttle:stock')->name('store');
            Route::post('/{stockRequest}/batal', [SupplyController::class, 'cancel'])->name('cancel');
            Route::get('/lapor', [SupplyController::class, 'loss'])->name('loss');
            Route::post('/lapor', [SupplyController::class, 'storeLoss'])->middleware('throttle:stock')->name('loss.store');
            Route::get('/sisa', [SupplyController::class, 'count'])->name('count');
            Route::post('/sisa', [SupplyController::class, 'storeCount'])->middleware('throttle:stock')->name('count.store');
        });

        Route::get('/krs', [KrsController::class, 'index'])->name('krs.index');
        Route::post('/krs', [KrsController::class, 'store'])->name('krs.store');
        Route::delete('/krs/{krsEntry}', [KrsController::class, 'destroy'])->name('krs.destroy');

    });
});

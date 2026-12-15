<?php

namespace App\Services\Stok;

use App\Enums\StockLossType;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\StockLoss;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Laporan barang rusak/terbuang dari karyawan stasiun (lini berstasiun). Hanya barang stasiunnya sendiri;
 * jumlah, alasan (diketik), dan foto wajib. Stok gudang tidak berubah: barangnya sudah keluar ke stasiun,
 * jadi laporan ini mengurangi saldo stasiun (dipakai di hitung sisa harian).
 */
class StationLoss
{
    public function __construct(
        private readonly StationSupply $supply,
        private readonly StockLedger $ledger,
    ) {}

    public function report(Employee $employee, int $itemId, StockLossType $type, float $quantity, string $reason, UploadedFile $photo): StockLoss
    {
        $outlet = $this->supply->outletFor($employee);
        if ($employee->station_id === null || $outlet === null) {
            throw ValidationException::withMessages(['stock_item_id' => 'Kamu belum punya stasiun atau outlet. Hubungi admin.']);
        }
        if (! in_array($itemId, $this->supply->itemsFor($employee)->modelKeys(), true)) {
            throw ValidationException::withMessages(['stock_item_id' => 'Barang ini bukan milik stasiunmu atau sudah nonaktif.']);
        }
        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah harus lebih dari 0.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Tulis alasannya.']);
        }

        $now = now();
        $disk = config('absensi.photo_disk');
        $path = $photo->storeAs(
            'stock-loss-photos/'.$now->format('Y/m'),
            $employee->code.'-'.$type->value.'-'.$now->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.'.($photo->extension() ?: 'jpg'),
            $disk,
        );
        if (! $path) {
            throw ValidationException::withMessages(['photo' => 'Foto gagal disimpan. Coba lagi.']);
        }

        try {
            $loss = StockLoss::create([
                'outlet_id' => $outlet->id,
                'station_id' => $employee->station_id,
                'stock_item_id' => $itemId,
                'employee_id' => $employee->id,
                'outlet_shift_id' => $this->ledger->shiftFor($outlet, $employee, today()),
                'loss_date' => today()->toDateString(),
                'type' => $type,
                'quantity' => round($quantity, 2),
                'reason' => trim($reason),
                'photo_path' => $path,
            ]);
        } catch (\Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }
        AuditLog::record("stock_loss_{$type->value}", "stock_loss:{$loss->id}", "{$loss->quantity}");

        return $loss;
    }
}

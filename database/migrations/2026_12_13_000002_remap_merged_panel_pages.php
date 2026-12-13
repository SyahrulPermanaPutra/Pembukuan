<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Halaman panel yang digabung: perbaiki centang akses manajer (users.panel_pages).
 *  - Periode Request -> Siapkan Jadwal (izin lihat ikut pindah).
 *  - Approval PIN -> dihapus, kini bagian dari daftar Karyawan (tidak otomatis memberi akses Karyawan).
 * Tanpa ini akun manajer lama kehilangan halaman dan form Akun Login gagal disimpan.
 */
return new class extends Migration
{
    private const PERIODS = 'App\Filament\Resources\RequestPeriods\RequestPeriodResource';

    private const PIN = 'App\Filament\Resources\PinChangeRequests\PinChangeRequestResource';

    private const PREPARE = 'App\Filament\Pages\GenerateSchedule';

    public function up(): void
    {
        foreach (DB::table('users')->whereNotNull('panel_pages')->get(['id', 'panel_pages']) as $user) {
            $old = json_decode($user->panel_pages, true) ?? [];
            $new = collect($old)
                ->map(fn (string $class) => $class === self::PERIODS ? self::PREPARE : $class)
                ->reject(fn (string $class) => $class === self::PIN)
                ->unique()->values()->all();

            if ($new !== $old) {
                DB::table('users')->where('id', $user->id)->update(['panel_pages' => json_encode($new)]);
            }
        }
    }

    public function down(): void
    {
        // Tidak bisa dikembalikan: halaman lamanya sudah tidak ada.
    }
};

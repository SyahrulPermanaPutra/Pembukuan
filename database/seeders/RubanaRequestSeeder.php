<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\ShiftRequest;
use App\Services\Jadwal\ShiftRequestService;
use Illuminate\Database\Seeder;

/**
 * Request jadwal karyawan Rubana (daftar dari tim, 13 Des 2026). Jalankan setelah RubanaSeeder:
 *   php artisan db:seed --class=RubanaRequestSeeder --force
 *
 *  - Jam kuliah/magang/bimbingan → KRS mingguan "tidak bisa sama sekali" (berlaku terus tiap bulan).
 *  - Pilihan shift & libur → request per tanggal, dari besok s.d. akhir bulan depan. Tanggal yang sudah
 *    digenerate dilewati; request yang sudah diisi karyawan tidak ditimpa.
 *
 * Tanpa data: Riyan & Irfan (bebas), Haura (berubah-ubah ikut dosen, diisi sendiri di portal → KRS).
 */
class RubanaRequestSeeder extends Seeder
{
    /** Kode => [keterangan, [hari ISO (1 = Senin) => [mulai, selesai]]]. "Pagi" dianggap mulai 07:00. */
    private const UNAVAILABLE = [
        'RB002' => ['Magang', [1 => ['11:00', '16:00'], 2 => ['11:00', '16:00'], 3 => ['11:00', '16:00'], 4 => ['11:00', '16:00'], 5 => ['11:00', '16:00']]], // Fiza (jam bisa berubah)
        'RB004' => ['Tidak bisa pagi', [1 => ['07:00', '11:00']]], // Tarysa (Sasa)
        'RB006' => ['Kuliah', [1 => ['09:00', '15:00'], 2 => ['09:00', '12:00'], 3 => ['12:00', '17:00']]], // Fernanda
        'RB007' => ['Kuliah', [3 => ['08:00', '10:00'], 4 => ['12:00', '15:00']]], // Abhy
        'RB011' => ['Kuliah', [1 => ['07:00', '17:00'], 3 => ['07:00', '13:00'], 5 => ['07:00', '17:00']]], // Adam
    ];

    /** Kode => [hari ISO => shift]. "M2,CL" = bisa salah satunya. */
    private const SHIFTS = [
        'RB003' => [2 => 'M2,CL', 3 => 'M2,CL', 4 => 'CL', 5 => 'CL'], // Chelsea
        'RB010' => [3 => 'M2,CL', 4 => 'M2,CL', 6 => 'OP', 7 => ShiftRequest::LEAVE], // Akmal
    ];

    public function run(ShiftRequestService $service): void
    {
        $employees = Employee::query()->whereIn('code', array_keys(self::UNAVAILABLE + self::SHIFTS))->get()->keyBy('code');
        $missing = array_diff(array_keys(self::UNAVAILABLE + self::SHIFTS), $employees->keys()->all());
        if ($missing !== []) {
            $this->command?->error('Karyawan '.implode(', ', $missing).' tidak ditemukan. Jalankan RubanaSeeder dulu.');

            return;
        }

        foreach (self::UNAVAILABLE as $code => [$course, $days]) {
            foreach ($days as $day => [$start, $end]) {
                $employees[$code]->krsEntries()->firstOrCreate(
                    ['day_of_week' => $day, 'start_time' => $start, 'end_time' => $end],
                    ['course' => $course, 'is_strict' => true],
                );
            }
            $this->command?->info("{$code} {$employees[$code]->name}: ".count($days).' hari KRS.');
        }

        $from = now()->addDay()->startOfDay();
        $until = now()->addMonthNoOverflow()->endOfMonth();
        foreach (self::SHIFTS as $code => $days) {
            $employee = $employees[$code];
            $unknown = array_diff(ShiftRequest::split(implode(',', $days)), ShiftRequestService::choices($employee->business_line_id));
            if ($unknown !== []) {
                $this->command?->warn('Shift '.implode(', ', array_unique($unknown)).' belum ada di outlet Rubana: buat dulu di tab Shift sebelum generate.');
            }

            $generated = [];
            $created = 0;
            for ($date = $from->copy(); $date <= $until; $date = $date->addDay()) {
                $generated[$date->format('Y-m')] ??= $service->generatedDates($date->year, $date->month, $employee->business_line_id);
                if (! isset($days[$date->dayOfWeekIso]) || isset($generated[$date->format('Y-m')][$date->toDateString()])) {
                    continue;
                }
                $request = $employee->shiftRequests()->firstOrCreate(['date' => $date->toDateString()], ['shift' => $days[$date->dayOfWeekIso]]);
                $created += (int) $request->wasRecentlyCreated;
            }
            $this->command?->info("{$code} {$employee->name}: {$created} request baru ({$from->toDateString()} s.d. {$until->toDateString()}).");
        }
    }
}

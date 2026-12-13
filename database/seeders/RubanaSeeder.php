<?php

namespace Database\Seeders;

use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\Station;
use Illuminate\Database\Seeder;

/**
 * Data awal lini bisnis Rubana (cafe, terpisah dari lini Cafe/Tiada Tara: menu, stok, jam shift, dan
 * karyawannya sendiri; yang sama hanya nama stasiun & kode shift). Dari jadwal Rubana awal Des 2026.
 * Aman dijalankan ulang (yang sudah ada tidak ditimpa):
 *   php artisan db:seed --class=RubanaSeeder --force
 *
 * Shift TIDAK dibuat di sini karena jamnya berbeda dari Tiada Tara dan belum pasti. Setelah seed admin:
 *  - Lini Bisnis → Rubana: domain portal karyawan
 *  - Outlet → Rubana: koordinat & radius absensi; tab Shift → buat OP, M1, M2, CL, dst. dengan jam Rubana,
 *    lalu Minimal orang per stasiun (OP 1 & CL 1 tiap stasiun)
 *  - Karyawan: cek kode login (RB001…), PIN awal = SEED_EMPLOYEE_PIN (wajib diganti)
 */
class RubanaSeeder extends Seeder
{
    /** Stasiun => [total orang per hari Senin–Jumat, Sabtu–Minggu]. */
    private const NEEDS = [
        'Bar' => [4, 4],
        'CS & Server' => [2, 2],
        'Kitchen' => [4, 4],
    ];

    /** Stasiun => [kode => nama]. */
    private const EMPLOYEES = [
        'Bar' => ['RB001' => 'Dipa', 'RB002' => 'Fiza', 'RB003' => 'Chelsea', 'RB004' => 'Tarysa', 'RB005' => 'Haura', 'RB006' => 'Fernanda', 'RB007' => 'Abhy'],
        'CS & Server' => ['RB008' => 'Riyan', 'RB009' => 'Irfan', 'RB010' => 'Akmal', 'RB011' => 'Adam'],
        'Kitchen' => ['RB012' => 'Aziz', 'RB013' => 'Farrel', 'RB014' => 'Sherina', 'RB015' => 'Aji', 'RB016' => 'Yeona', 'RB017' => 'Abdil'],
    ];

    public function run(): void
    {
        $line = BusinessLine::firstOrCreate(['code' => 'rubana'], ['name' => 'Rubana', 'sort_order' => 2, 'is_active' => true]);

        $outlet = Outlet::firstOrCreate(['code' => 'rubana'], [
            'business_line_id' => $line->id,
            'name' => 'Rubana',
            'sort_order' => 200,
            'is_active' => true,
            'website_visible' => false, // website deganndhul.com hanya untuk outlet Degan
        ]);

        $stations = [];
        $order = 0;
        foreach (self::NEEDS as $name => [$weekday, $weekend]) {
            $stations[$name] = Station::firstOrCreate(['business_line_id' => $line->id, 'name' => $name], ['sort_order' => $order++]);
            $outlet->stationNeeds()->firstOrCreate(['station_id' => $stations[$name]->id], ['weekday_need' => $weekday, 'weekend_need' => $weekend]);
        }

        $pin = (string) config('seed.employee_pin');
        $created = 0;
        foreach (self::EMPLOYEES as $stationName => $people) {
            foreach ($people as $code => $name) {
                $employee = Employee::firstOrCreate(['code' => $code], [
                    'business_line_id' => $line->id,
                    'station_id' => $stations[$stationName]->id,
                    'name' => $name,
                    'is_fulltime' => false,
                    'is_active' => true,
                    'team_outlet_id' => $outlet->id,
                ]);
                if ($employee->wasRecentlyCreated && $pin !== '') {
                    $employee->forceFill(['pin' => $pin, 'pin_is_default' => true])->save();
                }
                $created += (int) $employee->wasRecentlyCreated;
            }
        }

        $this->command?->info("Lini Rubana siap: outlet {$outlet->name}, ".count($stations)." stasiun, {$created} karyawan baru.");
        $this->command?->warn('Lengkapi di panel: domain portal lini Rubana, koordinat outlet, dan shift Rubana (jam + minimal OP/CL per stasiun).');
    }
}

<?php

namespace Database\Seeders;

use App\Enums\ShiftFillMode;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\Station;
use Illuminate\Database\Seeder;

/**
 * Data awal uji coba lini Cafe: Toko Kopi Tiada Tara (dari spreadsheet jadwal owner, Des 2026).
 * Aman dijalankan ulang (yang sudah ada tidak ditimpa):
 *   php artisan db:seed --class=CafeTiadaTaraSeeder --force
 *
 * Setelah itu admin melengkapi di panel:
 *  - Lini Bisnis → Cafe: domain portal (mis. tiadatara.deganndhul.com)
 *  - Outlet → Toko Kopi Tiada Tara: koordinat & radius absensi, lalu tab Shift → kebutuhan orang per stasiun
 *    (diisi 0 di sini; generator tidak membuat slot sampai angkanya diisi)
 *  - Karyawan: PIN awal = SEED_EMPLOYEE_PIN (wajib diganti), stasiun sudah terisi
 */
class CafeTiadaTaraSeeder extends Seeder
{
    /** Kode shift => [label, masuk, pulang] (legenda spreadsheet; jam kerja termasuk istirahat 30 menit). */
    private const SHIFTS = [
        'OP' => ['Opening', '07:30', '16:00'],
        'M1' => ['Middle 1', '11:00', '19:30'],
        'M2' => ['Middle 2', '15:30', '00:00'],
        'M3' => ['Middle 3', '21:00', '05:30'],
        'M4' => ['Middle 4', '22:00', '06:30'],
        'CL' => ['Closing', '18:30', '03:00'],
        'N' => ['Night', '23:15', '07:45'],
        'Split' => ['Split', '07:30', '12:30'],
        'PP' => ['Part Pagi', '07:30', '12:30'],
        'PM' => ['Part Malam', '22:45', '03:00'],
    ];

    /** Stasiun => [kode => nama] (jadwal Tiada Tara terbaru). */
    private const EMPLOYEES = [
        'Bar' => ['TT003' => 'Ailsa', 'TT028' => 'Clara', 'TT035' => 'Davi', 'TT040' => 'Elva', 'TT034' => 'Abhy', 'TT029' => 'Chessa', 'TT031' => 'Fadhil'],
        'CS & Server' => ['TT039' => 'Abiyyu', 'TT041' => 'Leo', 'TT043' => 'Ramzi', 'TT012' => 'Nanda'],
        'Kitchen' => ['TT013' => 'Sasa', 'TT017' => 'Esia', 'TT030' => 'Faisal', 'TT023' => 'Adi', 'TT022' => 'Kevin', 'TT044' => 'Evan'],
    ];

    public function run(): void
    {
        $line = BusinessLine::firstOrCreate(['code' => 'cafe'], ['name' => 'Cafe', 'sort_order' => 1, 'is_active' => true]);

        $stations = [];
        foreach (array_keys(self::EMPLOYEES) as $i => $name) {
            $stations[$name] = Station::firstOrCreate(['business_line_id' => $line->id, 'name' => $name], ['sort_order' => $i]);
        }

        $outlet = Outlet::firstOrCreate(['code' => 'tiada-tara'], [
            'business_line_id' => $line->id,
            'name' => 'Toko Kopi Tiada Tara',
            'sort_order' => 100,
            'is_active' => true,
        ]);

        $order = 0;
        foreach (self::SHIFTS as $code => [$label, $start, $end]) {
            $shift = $outlet->shifts()->firstOrCreate(['name' => $code], [
                'label' => $label,
                'start_time' => $start,
                'end_time' => $end,
                'capacity' => 0,
                'fill_mode' => ShiftFillMode::Request,
                'requires_recap' => false, // rekap kasir (LK) cafe menyusul di tahap berikutnya
                'sort_order' => $order++,
            ]);
            foreach ($stations as $station) {
                $shift->stationCapacities()->firstOrCreate(['station_id' => $station->id], ['weekday_capacity' => 0, 'weekend_capacity' => 0]);
            }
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

        $this->command?->info("Lini Cafe siap: outlet {$outlet->name}, ".count(self::SHIFTS).' shift, '.count($stations)." stasiun, {$created} karyawan baru.");
        $this->command?->warn('Lengkapi di panel: domain portal lini Cafe, koordinat outlet, dan kebutuhan orang per stasiun di tiap shift.');
    }
}

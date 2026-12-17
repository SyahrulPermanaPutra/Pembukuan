<?php

namespace Database\Seeders;

use App\Enums\ShiftFillMode;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\Station;
use Illuminate\Database\Seeder;

/**
 * Data DUMMY untuk developer lokal: susunan sama dengan produksi (lini Degan Ndhul, Cafe/Tiada Tara, Rubana;
 * outlet, shift, stasiun, master barang), tapi karyawan lini kafe memakai nama karangan.
 * Jangan dijalankan di server produksi. Untuk database lokal kosong:
 *   php artisan migrate:fresh --seed --seeder=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    /** Kebutuhan orang per stasiun per hari [Senin–Jumat, Sabtu–Minggu]. */
    private const NEEDS = ['Bar' => [4, 4], 'CS & Server' => [2, 2], 'Kitchen' => [4, 4]];

    /** Nama karangan, dibagi rata ke stasiun. */
    private const NAMES = ['Andi', 'Budi', 'Citra', 'Dewi', 'Eka', 'Fajar', 'Gita', 'Hadi', 'Indah', 'Joko', 'Kiki', 'Lina'];

    public function run(): void
    {
        // Degan Ndhul (outlet, shift, karyawan berkode, barang) + akun owner & PIN awal.
        $this->call(DatabaseSeeder::class);

        $this->seedCafeLine('cafe', 'Toko Kopi Tiada Tara', 'tiada-tara', 'Toko Kopi Tiada Tara', 'TT9', 1);
        $this->seedCafeLine('rubana', 'Rubana', 'rubana', 'Rubana', 'RB9', 2);

        // Master barang lini Cafe (tanpa riwayat stok).
        $this->call(CafeTiadaTaraStockSeeder::class);

        // Karyawan kafe baru dibuat setelah DatabaseSeeder, jadi PIN awalnya diisi di sini.
        $pin = (string) config('seed.employee_pin');
        if ($pin !== '') {
            Employee::query()->whereNull('pin')->get()
                ->each(fn (Employee $employee) => $employee->forceFill(['pin' => $pin, 'pin_is_default' => true])->save());
        }

        $this->command?->info('Data dummy siap. Kode login karyawan kafe: TT901–TT912 (Tiada Tara), RB901–RB912 (Rubana).');
    }

    private function seedCafeLine(string $lineCode, string $lineName, string $outletCode, string $outletName, string $codePrefix, int $order): void
    {
        $line = BusinessLine::firstOrCreate(['code' => $lineCode], ['name' => $lineName, 'sort_order' => $order, 'is_active' => true]);
        $outlet = Outlet::firstOrCreate(['code' => $outletCode], [
            'business_line_id' => $line->id,
            'name' => $outletName,
            'sort_order' => $order * 100,
            'is_active' => true,
            'website_visible' => false,
        ]);

        $stations = [];
        $i = 0;
        foreach (self::NEEDS as $name => [$weekday, $weekend]) {
            $stations[$name] = Station::firstOrCreate(['business_line_id' => $line->id, 'name' => $name], ['sort_order' => $i++]);
            $outlet->stationNeeds()->firstOrCreate(['station_id' => $stations[$name]->id], ['weekday_need' => $weekday, 'weekend_need' => $weekend]);
        }

        $i = 0;
        foreach (CafeTiadaTaraSeeder::SHIFTS as $code => [$label, $start, $end]) {
            $shift = $outlet->shifts()->firstOrCreate(['name' => $code], [
                'label' => $label,
                'start_time' => $start,
                'end_time' => $end,
                'capacity' => 0,
                'fill_mode' => ShiftFillMode::Request,
                'requires_recap' => false,
                'sort_order' => $i++,
            ]);
            foreach ($stations as $station) {
                $shift->stationCapacities()->firstOrCreate(['station_id' => $station->id], ['weekday_capacity' => 0, 'weekend_capacity' => 0]);
            }
        }

        $stationList = array_values($stations);
        foreach (self::NAMES as $n => $name) {
            Employee::firstOrCreate(['code' => $codePrefix.str_pad((string) ($n + 1), 2, '0', STR_PAD_LEFT)], [
                'business_line_id' => $line->id,
                'station_id' => $stationList[$n % count($stationList)]->id,
                'name' => $name,
                'is_fulltime' => false,
                'is_active' => true,
                'team_outlet_id' => $outlet->id,
            ]);
        }
    }
}

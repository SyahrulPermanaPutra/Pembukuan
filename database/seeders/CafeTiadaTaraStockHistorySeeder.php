<?php

namespace Database\Seeders;

use App\Enums\StockMovementType;
use App\Models\Outlet;
use App\Models\StockCount;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat stok gudang Toko Kopi Tiada Tara Desember 2026 dari spreadsheet rekap owner (tab BAR & KITCHEN),
 * data di data/tiada-tara-stok-2026-12.json: per barang saldo awal 1 Des, per tanggal [keluar, masuk], dan SO.
 *  - Saldo awal → Penyesuaian tgl 1; keluar → Pemakaian; IN → Barang masuk (semua tanpa shift/karyawan, catatan "Impor spreadsheet").
 *  - SO sesudah tanggal X → stok opname pagi tanggal X+1 (hanya barang yang diisi SO-nya; SO kosong = tidak dihitung).
 * Ditulis langsung (bukan lewat StockLedger) karena ini impor data lama tanpa pelaku. Hanya jalan bila outlet
 * belum punya pergerakan stok sama sekali, jadi tidak bisa terdobel. Jalankan sesudah CafeTiadaTaraStockSeeder:
 *   php artisan db:seed --class=CafeTiadaTaraStockHistorySeeder --force
 */
class CafeTiadaTaraStockHistorySeeder extends Seeder
{
    private const NOTE = 'Impor spreadsheet';

    public function run(): void
    {
        $outlet = Outlet::firstWhere('code', 'tiada-tara');
        if ($outlet === null) {
            $this->command?->error('Outlet tiada-tara belum ada. Jalankan CafeTiadaTaraSeeder dulu.');

            return;
        }
        if (StockMovement::where('outlet_id', $outlet->id)->exists() || StockCount::where('outlet_id', $outlet->id)->exists()) {
            $this->command?->error("{$outlet->name} sudah punya catatan stok; impor dibatalkan agar tidak terdobel.");

            return;
        }

        /** @var array<string, array{opening: float|int, days: array<string, array{0: float|int, 1: float|int}>, counts: array<string, float|int>}> $data */
        $data = json_decode(file_get_contents(__DIR__.'/data/tiada-tara-stok-2026-12.json'), true, flags: JSON_THROW_ON_ERROR);
        $items = StockItem::forLine($outlet)->whereIn('name', array_keys($data))->pluck('id', 'name');
        $missing = array_diff(array_keys($data), $items->keys()->all());
        if ($missing !== []) {
            $this->command?->error('Barang belum ada (jalankan CafeTiadaTaraStockSeeder dulu): '.implode(', ', $missing));

            return;
        }

        $month = CarbonImmutable::create(2026, 12, 1);
        DB::transaction(function () use ($outlet, $data, $items, $month) {
            $levels = [];
            $usageSinceCount = [];
            foreach ($items as $name => $id) {
                $levels[$name] = StockLevel::firstOrCreate(['outlet_id' => $outlet->id, 'stock_item_id' => $id], ['quantity' => 0]);
                $usageSinceCount[$name] = 0;
                if ($data[$name]['opening'] != 0) {
                    $this->move($levels[$name], StockMovementType::Adjustment, $data[$name]['opening'], $month->setTime(7, 0), ['note' => 'Saldo awal 1 Des ('.self::NOTE.')']);
                }
            }

            for ($day = 1; $day <= $month->daysInMonth; $day++) {
                $date = $month->setDay($day);

                // SO di spreadsheet ada sesudah kolom tanggal sebelumnya = opname pagi ini.
                $counted = array_filter($data, fn (array $row) => isset($row['counts'][(string) ($day - 1)]));
                if ($counted !== []) {
                    $count = new StockCount(['outlet_id' => $outlet->id, 'count_date' => $date->toDateString(), 'note' => self::NOTE]);
                    $count->created_at = $count->updated_at = $date->setTime(7, 30);
                    $count->save();
                    foreach ($counted as $name => $row) {
                        $level = $levels[$name];
                        $physical = round((float) $row['counts'][(string) ($day - 1)], 2);
                        $difference = round($physical - $level->quantity, 2);
                        $count->items()->create([
                            'stock_item_id' => $level->stock_item_id, 'usage_quantity' => round($usageSinceCount[$name], 2),
                            'system_quantity' => $level->quantity, 'physical_quantity' => $physical, 'difference' => $difference,
                        ]);
                        if ($difference != 0) {
                            $this->move($level, StockMovementType::Count, $difference, $date->setTime(7, 30), ['stock_count_id' => $count->id]);
                        }
                        $usageSinceCount[$name] = 0;
                    }
                }

                foreach ($data as $name => $row) {
                    [$usage, $in] = $row['days'][(string) $day] ?? [0, 0];
                    if ($usage != 0) {
                        $this->move($levels[$name], StockMovementType::Usage, -$usage, $date->setTime(22, 0), ['note' => self::NOTE]);
                        $usageSinceCount[$name] += $usage;
                    }
                    if ($in != 0) {
                        $this->move($levels[$name], StockMovementType::In, $in, $date->setTime(12, 0), ['note' => self::NOTE]);
                    }
                }
            }
        });

        $this->command?->info("{$outlet->name}: riwayat stok Desember diimpor untuk ".count($data).' barang ('
            .StockMovement::where('outlet_id', $outlet->id)->count().' pergerakan, '
            .StockCount::where('outlet_id', $outlet->id)->count().' opname).');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function move(StockLevel $level, StockMovementType $type, float $quantity, CarbonImmutable $at, array $extra = []): void
    {
        $movement = new StockMovement([
            'outlet_id' => $level->outlet_id, 'stock_item_id' => $level->stock_item_id, 'type' => $type,
            'quantity' => round($quantity, 2), 'movement_date' => $at->toDateString(),
        ] + $extra);
        $movement->created_at = $movement->updated_at = $at;
        $movement->save();

        $level->update(['quantity' => round($level->quantity + $quantity, 2)]);
    }
}

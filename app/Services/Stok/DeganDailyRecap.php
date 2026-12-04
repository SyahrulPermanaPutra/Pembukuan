<?php

namespace App\Services\Stok;

use App\Models\Employee;
use App\Models\Outlet;
use App\Models\StockItem;
use App\Models\StockLevel;
use Carbon\CarbonInterface;

/**
 * Rekap sisa degan (Putih = P, Ijo = I) per outlet untuk WhatsApp jam 00.00, dasar hitung belanja besok.
 * Sisa = saldo stok saat ini (setelah pemakaian shift, pemakaian POS & hitung fisik harian bila ada).
 * Butuh refill = sisa ≤ batas minimum outlet (Stok Terkini), atau sisa sudah 0/minus.
 * Outlet & barang mengikuti config `stok.rekap_degan` (urutannya sama dengan template Meta).
 */
class DeganDailyRecap
{
    /**
     * Tombol rekap di portal hanya untuk PIC semua outlet: penanggung jawab stok di setiap outlet rekap yang aktif.
     */
    public function allowedFor(Employee $employee): bool
    {
        $codes = Outlet::whereIn('code', array_keys(config('stok.rekap_degan.outlets')))->where('is_active', true)->pluck('code');

        return $codes->isNotEmpty()
            && $employee->stockOutlets()->whereIn('outlets.code', $codes)->count() === $codes->count();
    }

    /**
     * @return list<array{label: string, stock: array<string, float|null>, refill: list<string>}>
     */
    public function rows(): array
    {
        $config = config('stok.rekap_degan');
        $items = StockItem::where('daily_count', true)->get(['id', 'name']);
        $itemIds = [];
        foreach ($config['items'] as $letter => [, $pattern]) {
            $itemIds[$letter] = $items->first(fn (StockItem $item) => preg_match($pattern, $item->name))?->id;
        }
        $outlets = Outlet::whereIn('code', array_keys($config['outlets']))->get()->keyBy('code');

        $rows = [];
        foreach ($config['outlets'] as $code => $label) {
            $levels = isset($outlets[$code])
                ? StockLevel::where('outlet_id', $outlets[$code]->id)->whereIn('stock_item_id', array_filter($itemIds))->get()->keyBy('stock_item_id')
                : collect();
            $row = ['label' => $label, 'stock' => [], 'refill' => []];
            foreach ($itemIds as $letter => $itemId) {
                $level = $itemId ? $levels->get($itemId) : null;
                $row['stock'][$letter] = $level?->quantity;
                if ($level && ($level->isLow() || $level->quantity <= 0)) {
                    $row['refill'][] = $letter;
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Pesan lengkap (format owner), untuk pratinjau di terminal dan tombol Rekap Degan di portal PIC.
     *
     * @param  list<array{label: string, stock: array<string, float|null>, refill: list<string>}>  $rows
     */
    public function text(array $rows, CarbonInterface $date): string
    {
        $line = str_repeat('=', 33);
        $lines = ['📊 REKAP STOK HARIAN '.$date->translatedFormat('d M Y'), $line];
        foreach ($rows as $row) {
            $stock = collect($row['stock'])->map(fn ($qty, $letter) => str_pad("{$letter} = ".$this->qty($qty), 9))->implode('// ');
            $lines[] = str_pad($row['label'], 9).': '.rtrim($stock);
        }
        $lines[] = '';
        $lines[] = '⚠️ OUTLET YANG BUTUH REFILL';
        $lines[] = $line;
        foreach ($rows as $row) {
            if ($row['refill'] !== []) {
                $lines[] = str_pad($row['label'], 9).'-> Butuh: '.$this->refillOf($row);
            }
        }
        if (collect($rows)->every(fn ($row) => $row['refill'] === [])) {
            $lines[] = 'Semua outlet aman.';
        }

        return implode("\n", $lines);
    }

    /**
     * Isi variabel template Meta: {{1}} tanggal, lalu sisa tiap outlet × barang, terakhir daftar refill
     * dalam satu baris (variabel template tidak boleh berisi baris baru).
     *
     * @param  list<array{label: string, stock: array<string, float|null>, refill: list<string>}>  $rows
     * @return list<string>
     */
    public function templateParams(array $rows, CarbonInterface $date): array
    {
        $params = [$date->translatedFormat('d M Y')];
        foreach ($rows as $row) {
            foreach ($row['stock'] as $qty) {
                $params[] = $this->qty($qty);
            }
        }
        $refill = collect($rows)->filter(fn ($row) => $row['refill'] !== [])
            ->map(fn ($row) => $row['label'].': '.$this->refillOf($row))->implode(' | ');
        $params[] = $refill !== '' ? $refill : 'Semua outlet aman.';

        return $params;
    }

    private function refillOf(array $row): string
    {
        $names = config('stok.rekap_degan.items');

        return collect($row['refill'])->map(fn ($letter) => $names[$letter][0].' (Sisa: '.$this->qty($row['stock'][$letter]).')')->implode(' & ');
    }

    private function qty(?float $qty): string
    {
        return $qty === null ? '-' : Quantity::format($qty);
    }
}

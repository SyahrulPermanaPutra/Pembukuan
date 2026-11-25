<?php

namespace App\Console\Commands;

use App\Models\Outlet;
use App\Models\StockItem;
use App\Services\Stok\AutoUsage;
use App\Services\Stok\StockLedger;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Import rekap stok dari kertas lama (difoto lalu disalin ke CSV) untuk satu outlet.
 *
 * --harian  : kertas "Stock Opname Harian", satu baris per barang, kolom = tanggal 1..31.
 *             Isi sel "pagi/sore": "4/6" = pagi 4 sore 6, "5" = pagi saja, "/10" = sore saja.
 *             Barang pemakaian otomatis (Cup, Yakult, ...) di outlet POS tidak boleh diisi.
 * --mingguan: kertas "Stock Opname Mingguan", satu baris per angka: tanggal,jenis,barang,jumlah
 *             jenis = masuk | keluar | opname (opname = hitung fisik / FSK).
 *
 * Sel atau jumlah yang mengandung "?" = hasil baca foto yang belum pasti; import ditolak sampai
 * dicek. Semua dicatat urut tanggal (masuk → pemakaian → opname), jadi stok akhir = opname terakhir
 * ditambah catatan sesudahnya. Bagian yang sudah pernah dicatat dilewati, aman dijalankan ulang.
 */
class ImportStockRecap extends Command
{
    protected $signature = 'stok:import-rekap
        {outlet : Kode outlet, mis. keputih}
        {--harian= : CSV pemakaian harian (grid barang × tanggal)}
        {--bulan= : Bulan untuk CSV harian, mis. 2026-11}
        {--mingguan= : CSV opname mingguan (tanggal,jenis,barang,jumlah)}
        {--dry-run : Simulasi saja, tidak ada yang disimpan}';

    protected $description = 'Import rekap stok kertas (pemakaian harian, barang masuk, opname) ke buku stok';

    private const NOTE = 'Import rekap kertas';

    private const ORDER = ['masuk' => 0, 'pemakaian' => 1, 'opname' => 2];

    /** @var list<string> */
    private array $errors = [];

    public function handle(StockLedger $ledger): int
    {
        $this->errors = [];
        $outlet = Outlet::where('code', $this->argument('outlet'))->first();
        if (! $outlet) {
            $this->error("Outlet '{$this->argument('outlet')}' tidak ditemukan.");

            return self::FAILURE;
        }
        $shifts = ['pagi' => $outlet->shifts()->where('name', 'pagi')->value('id'), 'sore' => $outlet->shifts()->where('name', 'sore')->value('id')];
        $items = StockItem::all()->keyBy(fn (StockItem $i) => mb_strtolower(trim($i->name)));

        $events = [];
        if ($file = $this->option('harian')) {
            $events = array_merge($events, $this->dailyEvents($file, $outlet, $items, $shifts));
        }
        if ($file = $this->option('mingguan')) {
            $events = array_merge($events, $this->weeklyEvents($file, $items));
        }
        if ($this->errors !== []) {
            foreach ($this->errors as $error) {
                $this->error($error);
            }
            $this->line('Tidak ada yang disimpan. Perbaiki CSV lalu jalankan lagi.');

            return self::FAILURE;
        }
        usort($events, fn (array $a, array $b) => [$a['date'], self::ORDER[$a['kind']], $a['shift'] ?? ''] <=> [$b['date'], self::ORDER[$b['kind']], $b['shift'] ?? '']);

        $dryRun = (bool) $this->option('dry-run');
        $rows = [];
        DB::beginTransaction();
        try {
            foreach ($events as $e) {
                $date = CarbonImmutable::parse($e['date']);
                $label = $e['kind'].(isset($e['shift']) ? " {$e['shift']}" : '');
                try {
                    match ($e['kind']) {
                        'masuk' => $ledger->recordImportedInOut($outlet, $date, $e['qty'], self::NOTE),
                        'pemakaian' => $ledger->recordImportedUsage($outlet, $date, $shifts[$e['shift']], $e['qty'], self::NOTE),
                        'opname' => $ledger->recordImportedCount($outlet, $date, $e['qty'], self::NOTE),
                    };
                    $rows[] = [$e['date'], $label, count($e['qty']), 'dicatat'];
                } catch (ValidationException $ex) {
                    $rows[] = [$e['date'], $label, count($e['qty']), 'dilewati: '.collect($ex->errors())->flatten()->first()];
                }
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $ex) {
            DB::rollBack();
            throw $ex;
        }

        $this->table(['Tanggal', 'Catatan', 'Barang', 'Hasil'], $rows);
        $this->info(($dryRun ? '[SIMULASI] ' : '')."{$outlet->name}: ".count($rows).' catatan diproses.');

        return self::SUCCESS;
    }

    /**
     * @param  Collection<string, StockItem>  $items
     * @param  array{pagi: ?int, sore: ?int}  $shifts
     * @return list<array<string, mixed>>
     */
    private function dailyEvents(string $file, Outlet $outlet, $items, array $shifts): array
    {
        $month = $this->option('bulan');
        if (! $month || ! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $this->errors[] = 'Isi --bulan=YYYY-MM untuk CSV harian.';

            return [];
        }
        if (! $shifts['pagi'] || ! $shifts['sore']) {
            $this->errors[] = "{$outlet->name} belum punya shift 'pagi' dan 'sore'.";

            return [];
        }

        $rows = $this->readCsv($file);
        $days = array_slice(array_shift($rows) ?? [], 1);
        $byShift = [];
        foreach ($rows as $line => $row) {
            $item = $this->item($items, $row[0] ?? '', $file, $line + 2);
            if (! $item) {
                continue;
            }
            foreach ($days as $col => $day) {
                $cell = trim($row[$col + 1] ?? '');
                if ($cell === '') {
                    continue;
                }
                $where = "{$file} baris ".($line + 2).", {$item->name} tgl {$day}";
                if (str_contains($cell, '?')) {
                    $this->errors[] = "{$where}: '{$cell}' belum dicek.";

                    continue;
                }
                if (! preg_match('#^(\d+(?:[.,]\d+)?)?\s*(?:/\s*(\d+(?:[.,]\d+)?)?)?$#', $cell, $m)) {
                    $this->errors[] = "{$where}: '{$cell}' bukan format pagi/sore.";

                    continue;
                }
                if (AutoUsage::covers($item, $outlet)) {
                    $this->errors[] = "{$where}: {$item->name} dicatat otomatis dari POS, kosongkan.";

                    continue;
                }
                $date = sprintf('%s-%02d', $month, (int) $day);
                foreach (['pagi' => $m[1] ?? '', 'sore' => $m[2] ?? ''] as $shift => $qty) {
                    $qty = (float) str_replace(',', '.', $qty);
                    if ($qty > 0) {
                        $byShift["{$date}|{$shift}"][$item->id] = $qty;
                    }
                }
            }
        }

        return collect($byShift)->map(function (array $qty, string $key) {
            [$date, $shift] = explode('|', $key);

            return ['date' => $date, 'kind' => 'pemakaian', 'shift' => $shift, 'qty' => $qty];
        })->values()->all();
    }

    /**
     * @param  Collection<string, StockItem>  $items
     * @return list<array<string, mixed>>
     */
    private function weeklyEvents(string $file, $items): array
    {
        $rows = $this->readCsv($file);
        array_shift($rows);
        $grouped = [];
        foreach ($rows as $line => $row) {
            [$date, $kind, $name, $qty] = array_pad(array_map('trim', $row), 4, '');
            $where = "{$file} baris ".($line + 2);
            if (str_contains("{$date}{$qty}", '?')) {
                $this->errors[] = "{$where}: {$name} {$kind} '{$date}' '{$qty}' belum dicek.";

                continue;
            }
            $item = $this->item($items, $name, $file, $line + 2);
            if (! $item) {
                continue;
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! in_array($kind, ['masuk', 'keluar', 'opname'], true) || ! is_numeric($qty) || $qty < 0) {
                $this->errors[] = "{$where}: tanggal/jenis/jumlah tidak valid.";

                continue;
            }
            $group = $kind === 'opname' ? 'opname' : 'masuk';
            $signed = $kind === 'keluar' ? -(float) $qty : (float) $qty;
            if ($group === 'opname') {
                $grouped["{$date}|opname"][$item->id] = $signed;
            } elseif ($signed != 0) {
                $grouped["{$date}|masuk"][$item->id] = ($grouped["{$date}|masuk"][$item->id] ?? 0) + $signed;
            }
        }

        return collect($grouped)->map(function (array $qty, string $key) {
            [$date, $kind] = explode('|', $key);

            return ['date' => $date, 'kind' => $kind, 'qty' => array_filter($qty, fn ($q) => $kind === 'opname' || $q != 0)];
        })->filter(fn (array $e) => $e['qty'] !== [])->values()->all();
    }

    /**
     * @param  Collection<string, StockItem>  $items
     */
    private function item($items, string $name, string $file, int $line): ?StockItem
    {
        $item = $items->get(mb_strtolower(trim($name)));
        if (! $item) {
            $this->errors[] = "{$file} baris {$line}: barang '{$name}' tidak dikenal.";
        }

        return $item;
    }

    /**
     * @return list<list<string>>
     */
    private function readCsv(string $file): array
    {
        if (! is_readable($file)) {
            $this->errors[] = "File {$file} tidak bisa dibaca.";

            return [];
        }
        $rows = [];
        $handle = fopen($file, 'r');
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            if ($row !== [null] && trim(implode('', $row)) !== '' && ! str_starts_with(trim($row[0] ?? ''), '#')) {
                $rows[] = $row;
            }
        }
        fclose($handle);

        return $rows;
    }
}

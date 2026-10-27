<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\BookkeepingEntry;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Import rekap pembukuan dari spreadsheet lama (diekspor ke CSV) ke bookkeeping_entries
 * beserta petugasnya (bookkeeping_entry_employees).
 *
 * Format CSV (satu baris = satu shift):
 *   tanggal,shift,kode,jam,transaksi,cash,qris,gofood,grabfood,spfood,tf_pesanan,selisih_sheet
 *   2026-10-01,1,NUR-AFN,08.30-16.00,1584100,612000,440000,140500,11200,410900,0,30500
 *
 * - shift 1 = pagi, 2 = sore (sama seperti migrasi kasir lama)
 * - selisih dihitung ulang oleh model lalu dibandingkan dengan selisih_sheet
 * - baris yang janggal (jam tidak terbaca, kode ganda, selisih beda) tetap masuk
 *   tetapi DITANDAI (is_flagged) agar ditinjau admin sebelum dihitung gaji
 * - aman dijalankan ulang: shift yang sudah ada rekapnya dilewati
 * - petugas hasil import tidak punya konfirmasi PIN (confirmed_at = null)
 */
class ImportBookkeepingCsv extends Command
{
    protected $signature = 'kasir:import-csv
        {file : Path file CSV}
        {--outlet= : Kode outlet tujuan, mis. ketintang}
        {--alias=* : Pemetaan kode spreadsheet ke kode karyawan, mis. --alias=ALX=ALEX}
        {--dry-run : Simulasi saja, tidak ada yang disimpan}';

    protected $description = 'Import rekap pembukuan spreadsheet (CSV) ke database';

    private const MONEY = ['transaksi', 'cash', 'qris', 'gofood', 'grabfood', 'spfood', 'tf_pesanan'];

    private const SHIFT_NAMES = [1 => 'pagi', 2 => 'sore'];

    public function handle(): int
    {
        $outlet = Outlet::where('code', $this->option('outlet'))->first();
        if (! $outlet) {
            $this->error("Outlet dengan kode '{$this->option('outlet')}' tidak ditemukan. Pakai --outlet=<kode>.");

            return self::FAILURE;
        }

        $shifts = [];
        foreach (self::SHIFT_NAMES as $number => $name) {
            $shifts[$number] = $outlet->shifts()->where('name', $name)->first()
                ?? $this->fail("Outlet {$outlet->name} belum punya shift '{$name}'. Tambahkan di panel (Outlet → Shift).");
        }

        $rows = $this->readCsv($this->argument('file'));
        $aliases = $this->aliases();

        // Semua kode harus dikenal dulu sebelum apa pun disimpan.
        $codes = collect($rows)->flatMap(fn (array $r) => $this->codes($r['kode'], $aliases)['codes'])->unique()->values();
        $employees = Employee::whereIn('code', $codes)->get()->keyBy('code');
        $unknown = $codes->diff($employees->keys());
        if ($unknown->isNotEmpty()) {
            $this->error('Kode karyawan tidak dikenal: '.$unknown->implode(', '));
            $this->line('Tambahkan karyawannya di panel, atau petakan dengan --alias=KODE_SHEET=KODE_SISTEM.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $report = [];
        $stats = ['baru' => 0, 'ditandai' => 0, 'dilewati' => 0];

        DB::beginTransaction();
        try {
            foreach ($rows as $line => $row) {
                $report[] = $this->importRow($outlet, $shifts, $employees, $aliases, $row, $line, $stats);
            }
            AuditLog::record('bookkeeping_imported', "outlet:{$outlet->id}", basename($this->argument('file'))." ({$stats['baru']} rekap)");
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->table(['Tanggal', 'Shift', 'Petugas', 'Transaksi', 'Selisih', 'Status', 'Catatan'], $report);
        $this->info(sprintf('%s%d rekap baru (%d ditandai untuk ditinjau), %d dilewati.',
            $dryRun ? '[SIMULASI, tidak disimpan] ' : '', $stats['baru'], $stats['ditandai'], $stats['dilewati']));

        return self::SUCCESS;
    }

    /**
     * @param  array<int, OutletShift>  $shifts
     * @param  Collection<string, Employee>  $employees
     * @param  array<string, string>  $aliases
     * @param  array<string, string>  $row
     * @param  array<string, int>  $stats
     * @return list<string>
     */
    private function importRow(Outlet $outlet, array $shifts, $employees, array $aliases, array $row, int $line, array &$stats): array
    {
        $date = $row['tanggal'];
        $shift = $shifts[(int) $row['shift']] ?? $this->fail("Baris {$line}: shift '{$row['shift']}' harus 1 atau 2.");
        $amounts = collect(self::MONEY)->mapWithKeys(fn (string $f) => [$f => (int) ($row[$f] ?? 0)])->all();
        ['codes' => $codes, 'problems' => $problems] = $this->codes($row['kode'], $aliases);
        $summary = fn (string $status, string $note, ?int $selisih = null) => [
            $date, $shift->label, implode(', ', $codes) ?: '-', number_format($amounts['transaksi'], 0, ',', '.'),
            $selisih === null ? '-' : number_format($selisih, 0, ',', '.'), $status, $note,
        ];

        if (BookkeepingEntry::where('outlet_id', $outlet->id)->where('entry_date', $date)->where('outlet_shift_id', $shift->id)->exists()) {
            $stats['dilewati']++;

            return $summary('dilewati', 'Shift ini sudah punya rekap');
        }
        if ($codes === []) {
            $stats['dilewati']++;

            return $summary('dilewati', 'Tidak ada kode petugas');
        }

        [$start, $end, $timeProblems] = $this->times($row['jam'] ?? '', $shift);
        $problems = [...$problems, ...$timeProblems];

        $entry = BookkeepingEntry::create($amounts + [
            'outlet_id' => $outlet->id,
            'outlet_shift_id' => $shift->id,
            'entry_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'employee_id' => $employees[$codes[0]]->id,
            'created_by' => null,
        ]);

        if (($row['selisih_sheet'] ?? '') !== '' && (int) $row['selisih_sheet'] !== (int) $entry->selisih) {
            $problems[] = "selisih sheet {$row['selisih_sheet']} ≠ hitungan sistem {$entry->selisih}";
        }

        $slots = ScheduleSlot::query()->where('outlet_shift_id', $shift->id)->where('date', $date)
            ->whereNotNull('employee_id')->pluck('id', 'employee_id');

        foreach ($codes as $code) {
            $employeeId = $employees[$code]->id;
            try {
                DB::transaction(fn () => $entry->participants()->create([
                    'employee_id' => $employeeId,
                    'outlet_shift_id' => $shift->id,
                    'work_date' => $date,
                    'schedule_slot_id' => $slots[$employeeId] ?? null,
                    'is_scheduled' => isset($slots[$employeeId]),
                    'confirmed_at' => null,
                ]));
            } catch (UniqueConstraintViolationException) {
                $problems[] = "{$code} sudah tercatat bertugas di shift ini pada rekap lain";
            }
        }

        if ($problems !== []) {
            $entry->update(['is_flagged' => true, 'flag_reason' => Str::limit('Import spreadsheet: '.implode('; ', $problems), 250)]);
            $stats['ditandai']++;
        }
        $stats['baru']++;

        return $summary($problems ? 'ditandai' : 'baru', implode('; ', $problems), (int) $entry->selisih);
    }

    /**
     * "NUR-AFN", "WHY NUR", "DNI - NUR" → ['NUR', 'AFN']
     *
     * @param  array<string, string>  $aliases
     * @return array{codes: list<string>, problems: list<string>}
     */
    private function codes(string $raw, array $aliases): array
    {
        $codes = [];
        $problems = [];
        foreach (preg_split('/[\s\-\/,]+/', Str::upper(trim($raw)), -1, PREG_SPLIT_NO_EMPTY) as $code) {
            $mapped = $aliases[$code] ?? $code;
            if (in_array($mapped, $codes, true)) {
                $problems[] = "kode {$code} tertulis dua kali ('{$raw}')";

                continue;
            }
            $codes[] = $mapped;
        }

        return ['codes' => $codes, 'problems' => $problems];
    }

    /**
     * Jam spreadsheet ditulis bebas: "08.30-16.00", "08:30-16:02", "08,.30-16.00", "1600-23.00", "9:19".
     *
     * @return array{0: ?string, 1: ?string, 2: list<string>}
     */
    private function times(string $raw, OutletShift $shift): array
    {
        $clean = preg_replace(['/\s+/', '/[,:]/', '/\.{2,}/'], ['', '.', '.'], $raw);
        if ($clean === '') {
            return [null, null, ['jam kosong']];
        }

        $parts = array_map(function (string $part) {
            if (! preg_match('/^(\d{1,2})\.?(\d{2})$/', $part, $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
                return null;
            }

            return sprintf('%02d:%02d', $m[1], $m[2]);
        }, explode('-', $clean, 2));

        [$start, $end] = [$parts[0] ?? null, $parts[1] ?? null];
        $problems = [];
        if ($start === null || ($end === null && count($parts) === 2)) {
            $problems[] = "jam '{$raw}' tidak terbaca";
        } elseif ($end === null) {
            $problems[] = "hanya ada satu jam ('{$raw}')";
        } elseif (! $shift->crossesMidnight() && $start >= $end) {
            $problems[] = "jam mulai {$start} setelah jam selesai {$end}";
        }

        return [$start, $end, $problems];
    }

    /**
     * @return array<string, string> kode sheet => kode sistem
     */
    private function aliases(): array
    {
        $map = [];
        foreach ($this->option('alias') as $pair) {
            [$from, $to] = array_pad(explode('=', Str::upper($pair), 2), 2, null);
            if ($from && $to) {
                $map[trim($from)] = trim($to);
            }
        }

        return $map;
    }

    /**
     * @return array<int, array<string, string>> nomor baris => kolom
     */
    private function readCsv(string $path): array
    {
        if (! is_readable($path)) {
            $this->fail("File tidak bisa dibaca: {$path}");
        }

        $handle = fopen($path, 'r');
        $header = array_map(fn ($h) => Str::lower(trim((string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF")), fgetcsv($handle) ?: []);
        $missing = array_diff(['tanggal', 'shift', 'kode', 'jam', ...self::MONEY], $header);
        if ($missing !== []) {
            $this->fail('Kolom CSV kurang: '.implode(', ', $missing));
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($handle)) !== false) {
            $line++;
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $rows[$line] = array_combine($header, array_pad(array_map('trim', $cells), count($header), ''));
        }
        fclose($handle);

        return $rows;
    }
}

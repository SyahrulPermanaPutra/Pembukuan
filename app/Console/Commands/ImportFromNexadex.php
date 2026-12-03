<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\BusinessLine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Impor data jadwal hasil scripts/migrasi-nexadex-export.php (server lama) ke server ini:
 * periode request, visibilitas jadwal, request shift, slot jadwal, catatan generate,
 * pengajuan tukar shift, PIN yang sudah diganti karyawan, dan (opsional) KRS.
 *
 * Relasi dicocokkan lewat kode karyawan, kode outlet, dan nama shift. Data yang sudah ada
 * di server ini tidak ditimpa: berhenti bila jadwal pada tanggal itu sudah ada, dan PIN
 * hanya diisi untuk karyawan yang di sini masih ber-PIN awal.
 */
class ImportFromNexadex extends Command
{
    protected $signature = 'migrasi:import
        {file : File JSON hasil ekspor server lama}
        {--krs : Ganti KRS karyawan yang berbeda dengan data server lama}
        {--dry-run : Simulasi saja, tidak ada yang disimpan}';

    protected $description = 'Impor jadwal & data karyawan dari server lama (kasir.nexadex.my.id)';

    /** @var array<string, int> */
    private array $employees = [];

    /** @var array<string, int> */
    private array $outlets = [];

    public function handle(): int
    {
        $data = json_decode((string) @file_get_contents($this->argument('file')), true);
        if (! is_array($data) || ! isset($data['from'], $data['schedule_slots'])) {
            $this->error('File tidak terbaca atau bukan hasil ekspor migrasi.');

            return self::FAILURE;
        }

        $this->employees = DB::table('employees')->pluck('id', 'code')->all();
        $this->outlets = DB::table('outlets')->pluck('id', 'code')->all();

        try {
            DB::transaction(function () use ($data) {
                $this->import($data);
                if ($this->option('dry-run')) {
                    throw new DryRun;
                }
            });
        } catch (DryRun) {
            $this->warn('Simulasi: tidak ada yang disimpan.');
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function import(array $data): void
    {
        $from = $data['from'];
        if (DB::table('schedule_slots')->where('date', '>=', $from)->exists()) {
            throw new RuntimeException("Jadwal mulai {$from} sudah ada di server ini; impor dibatalkan agar tidak dobel.");
        }

        $shifts = DB::table('outlet_shifts')->get(['id', 'outlet_id', 'name'])
            ->mapWithKeys(fn ($s) => [$s->outlet_id.'|'.$s->name => $s->id])->all();
        $now = now();
        $count = [];
        $line = BusinessLine::defaultId(); // data server lama = lini Degan

        foreach ($data['request_periods'] as $r) {
            $exists = DB::table('request_periods')->where('business_line_id', $line)->where('year', $r['year'])->where('month', $r['month'])->exists();
            if (! $exists) {
                DB::table('request_periods')->insert($r + ['business_line_id' => $line, 'created_at' => $now, 'updated_at' => $now]);
            }
            $count['Periode request'] = ($count['Periode request'] ?? 0) + ($exists ? 0 : 1);
        }

        foreach ($data['schedule_visibilities'] as $v) {
            DB::table('schedule_visibilities')->updateOrInsert(
                ['business_line_id' => $line, 'year' => $v['year'], 'month' => $v['month']],
                ['mode' => $v['mode'], 'date_from' => $v['date_from'], 'date_to' => $v['date_to'], 'created_at' => $now, 'updated_at' => $now],
            );
            $count['Visibilitas jadwal'] = ($count['Visibilitas jadwal'] ?? 0) + 1;
        }

        $count['Request shift'] = 0;
        foreach ($data['shift_requests'] as $r) {
            $employee = $this->employee($r['employee']);
            if (DB::table('shift_requests')->where('employee_id', $employee)->where('date', $r['date'])->exists()) {
                continue;
            }
            DB::table('shift_requests')->insert(['employee_id' => $employee] + array_diff_key($r, ['employee' => 1]));
            $count['Request shift']++;
        }

        foreach ($data['schedule_slots'] as $s) {
            $outlet = $this->outlet($s['outlet']);
            $shift = $shifts[$outlet.'|'.$s['shift']] ?? throw new RuntimeException("Shift {$s['shift']} tidak ada di outlet {$s['outlet']}.");
            DB::table('schedule_slots')->insert([
                'outlet_id' => $outlet, 'outlet_shift_id' => $shift, 'date' => $s['date'],
                'employee_id' => $s['employee'] === null ? null : $this->employee($s['employee']),
            ] + array_diff_key($s, ['outlet' => 1, 'shift' => 1, 'date' => 1, 'employee' => 1]));
        }
        $count['Slot jadwal'] = count($data['schedule_slots']);

        foreach ($data['schedule_notes'] as $n) {
            DB::table('schedule_notes')->insert([
                'outlet_id' => $n['outlet'] === null ? null : $this->outlet($n['outlet']),
                'employee_id' => $n['employee'] === null ? null : $this->employee($n['employee']),
            ] + array_diff_key($n, ['outlet' => 1, 'employee' => 1]));
        }
        $count['Catatan jadwal'] = count($data['schedule_notes']);

        $count['Tukar shift'] = 0;
        foreach ($data['shift_change_requests'] as $r) {
            $row = [
                'employee_id' => $this->employee($r['employee']),
                'substitute_employee_id' => $r['substitute'] === null ? null : $this->employee($r['substitute']),
                'decided_by_type' => $r['decided_by_employee'] === null ? null : 'employee',
                'decided_by_id' => $r['decided_by_employee'] === null ? null : $this->employee($r['decided_by_employee']),
            ] + array_diff_key($r, ['employee' => 1, 'substitute' => 1, 'decided_by_employee' => 1]);
            if (! DB::table('shift_change_requests')->where('employee_id', $row['employee_id'])->where('date', $row['date'])->where('created_at', $row['created_at'])->exists()) {
                DB::table('shift_change_requests')->insert($row);
                $count['Tukar shift']++;
            }
        }

        $pins = [];
        foreach ($data['pins'] as $p) {
            $updated = DB::table('employees')->where('id', $this->employee($p['employee']))->where('pin_is_default', true)
                ->update(['pin' => $p['pin'], 'pin_is_default' => false, 'updated_at' => $now]);
            if ($updated) {
                $pins[] = $p['employee'];
            }
        }
        $count['PIN baru'] = count($pins);

        $count['KRS diganti'] = 0;
        foreach (collect($data['krs_entries'])->groupBy('employee') as $code => $rows) {
            $employee = $this->employee($code);
            $new = $rows->map(fn ($k) => array_diff_key($k, ['employee' => 1]))->values()->all();
            $old = DB::table('krs_entries')->where('employee_id', $employee)->orderBy('day_of_week')->orderBy('start_time')
                ->get(['day_of_week', 'start_time', 'end_time', 'course'])->map(fn ($k) => (array) $k)->all();
            if ($old == $new) {
                continue;
            }
            $this->line("KRS {$code} berbeda (sini ".count($old).' baris, server lama '.count($new).' baris)'.($this->option('krs') ? ' → diganti' : ''));
            if ($this->option('krs')) {
                DB::table('krs_entries')->where('employee_id', $employee)->delete();
                DB::table('krs_entries')->insert(array_map(fn ($k) => $k + ['employee_id' => $employee, 'created_at' => $now, 'updated_at' => $now], $new));
                $count['KRS diganti']++;
            }
        }

        $this->table(['Data', 'Diimpor'], collect($count)->map(fn ($n, $k) => [$k, $n])->values()->all());
        if ($pins) {
            $this->line('PIN dari server lama: '.implode(', ', $pins));
        }

        AuditLog::record('migrasi_import', 'migrasi:nexadex', collect($count)->map(fn ($n, $k) => "{$k} {$n}")->implode(', ')." (mulai {$from})");
    }

    private function employee(string $code): int
    {
        return $this->employees[$code] ?? throw new RuntimeException("Kode karyawan {$code} tidak ada di server ini.");
    }

    private function outlet(string $code): int
    {
        return $this->outlets[$code] ?? throw new RuntimeException("Kode outlet {$code} tidak ada di server ini.");
    }
}

/** Penanda untuk membatalkan transaksi saat --dry-run. */
final class DryRun extends RuntimeException {}

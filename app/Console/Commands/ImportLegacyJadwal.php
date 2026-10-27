<?php

namespace App\Console\Commands;

use App\Enums\ScheduleNoteType;
use App\Enums\ScheduleSlotStatus;
use App\Enums\ShiftFillMode;
use App\Enums\VisibilityMode;
use App\Models\Employee;
use App\Models\KrsEntry;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleNote;
use App\Models\ScheduleSlot;
use App\Models\ScheduleVisibility;
use App\Models\Setting;
use App\Models\ShiftRequest;
use App\Support\IndonesianCalendar;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Memindahkan data aplikasi Flask jadwal-app (MySQL "jadwal_karyawan") ke skema Laravel.
 * Aman dijalankan ulang: outlet & karyawan dicocokkan (kode), jadwal pada rentang
 * tanggal data lama diganti.
 *
 * PIN lama tersimpan sebagai hash scrypt Werkzeug yang tidak bisa diverifikasi PHP,
 * sehingga karyawan hasil import perlu diatur PIN-nya oleh admin (aksi "Atur PIN").
 */
class ImportLegacyJadwal extends Command
{
    protected $signature = 'jadwal:import-legacy
        {--connection=jadwal_legacy : Koneksi database lama (config/database.php)}
        {--skip-schedule : Hanya master data & request, tanpa jadwal/catatan}';

    protected $description = 'Import data aplikasi jadwal lama (Flask) ke database ini';

    private ConnectionInterface $legacy;

    /** @var array<int, int> legacy outlet id => outlet id */
    private array $outletMap = [];

    /** @var array<int, int> legacy employee id => employee id */
    private array $employeeMap = [];

    /** @var array<string, int> */
    private array $stats = [];

    /** @var array<string, int> "outlet_id|nama shift" => outlet_shift_id */
    private array $shiftMap = [];

    public function handle(): int
    {
        $this->legacy = DB::connection($this->option('connection'));

        try {
            $this->legacy->getPdo();
        } catch (\Throwable $e) {
            $this->error('Tidak bisa terhubung ke database lama: '.$e->getMessage());

            return self::FAILURE;
        }

        DB::transaction(function () {
            $this->importOutlets();
            $this->importShifts();
            $this->importEmployees();
            $this->importRequests();
            $this->importKrs();
            if (! $this->option('skip-schedule')) {
                $this->importSchedule();
                $this->importNotes();
                $this->importVisibility();
            }
            $this->importSettings();
        });

        $this->table(['Data', 'Jumlah'], collect($this->stats)->map(fn ($n, $k) => [$k, $n])->values()->all());

        if ($needPin = $this->stats['karyawan perlu PIN baru'] ?? 0) {
            $this->warn("{$needPin} karyawan belum punya PIN yang bisa dipakai. Atur lewat panel admin: Karyawan → Atur PIN.");
        }

        return self::SUCCESS;
    }

    private function importOutlets(): void
    {
        foreach ($this->rows('outlets') as $row) {
            $plainName = trim(preg_replace('/^outlet\s+/i', '', $row->name));
            $code = Str::slug($plainName);

            $outlet = Outlet::where('code', $code)->first()
                ?? Outlet::where('name', $row->name)->first()
                ?? Outlet::where('name', 'like', '%'.$plainName)->first()
                ?? new Outlet(['name' => $row->name, 'code' => $code, 'is_active' => true]);

            $outlet->fill(array_filter([
                'address' => $outlet->address ?? ($row->alamat ?? null),
                'phone' => $outlet->phone ?? ($row->no_telp ?? null),
                'opening_hours' => $outlet->opening_hours ?? ($row->jam_operasional ?? null),
                'latitude' => $outlet->latitude ?? ($row->latitude ?? null),
                'longitude' => $outlet->longitude ?? ($row->longitude ?? null),
            ], fn ($v) => $v !== null));
            if (! $outlet->exists) {
                $outlet->sort_order = (int) $row->id;
            }
            $outlet->save();

            $this->outletMap[(int) $row->id] = $outlet->id;
            $this->bump('outlet');
        }
    }

    private function importShifts(): void
    {
        foreach ($this->rows('shifts_config') as $row) {
            if (! isset($this->outletMap[$row->outlet_id])) {
                continue;
            }
            OutletShift::updateOrCreate(
                ['outlet_id' => $this->outletMap[$row->outlet_id], 'name' => $row->shift_name],
                [
                    'label' => $row->label,
                    'start_time' => $row->jam_masuk,
                    'end_time' => $row->jam_pulang,
                    'capacity' => (int) $row->capacity,
                    'fill_mode' => ShiftFillMode::tryFrom($row->fill_mode) ?? ShiftFillMode::Request,
                    'sort_order' => (int) $row->sort_order,
                ],
            );
            $this->bump('konfigurasi shift');
        }
    }

    private function importEmployees(): void
    {
        $fulltimeOutletOf = $this->rows('outlets')
            ->filter(fn ($o) => ! empty($o->fulltime_employee_id))
            ->mapWithKeys(fn ($o) => [(int) $o->fulltime_employee_id => (int) $o->id]);

        foreach ($this->rows('employees') as $row) {
            $code = Str::upper(trim($row->code));
            $employee = Employee::firstOrNew(['code' => $code]);
            $isFulltime = (bool) $row->is_fulltime;
            $legacyOutlet = $row->outlet_id ?? $fulltimeOutletOf[$row->id] ?? null;

            $employee->fill([
                'name' => $row->name ?: $code,
                'is_fulltime' => $isFulltime,
                'is_active' => (bool) ($row->active ?? true),
                'outlet_id' => $isFulltime && $legacyOutlet ? ($this->outletMap[$legacyOutlet] ?? null) : null,
                'team_outlet_id' => isset($row->team_outlet_id) ? ($this->outletMap[$row->team_outlet_id] ?? null) : $employee->team_outlet_id,
                'secondary_outlet_id' => isset($row->secondary_outlet_id) ? ($this->outletMap[$row->secondary_outlet_id] ?? null) : $employee->secondary_outlet_id,
                'is_backup' => (bool) ($row->is_backup ?? false),
                'is_pic' => (bool) ($row->is_pic ?? false),
                'birth_place' => $row->tempat_lahir ?? null,
                'birth_date' => ($row->tanggal_lahir ?? null) ?: null,
                'domicile' => $row->domisili ?? null,
                'phone' => $row->no_hp ?? null,
                'email' => $row->email ?? null,
                'latitude' => $row->latitude ?? null,
                'longitude' => $row->longitude ?? null,
            ]);

            // PIN plaintext lama (belum pernah login di sistem lama) masih bisa dipindahkan.
            $legacyPin = (string) ($row->pin ?? '');
            if ($legacyPin !== '' && ctype_digit($legacyPin)) {
                $employee->pin = Hash::make($legacyPin);
            }
            $employee->save();

            if ($employee->pin === null) {
                $this->bump('karyawan perlu PIN baru');
            }
            $this->employeeMap[(int) $row->id] = $employee->id;
            $this->bump('karyawan');
        }
    }

    private function importRequests(): void
    {
        foreach ($this->rows('requests') as $row) {
            if (! $employeeId = $this->employeeMap[$row->employee_id] ?? null) {
                continue;
            }
            $request = ShiftRequest::firstOrNew(['employee_id' => $employeeId, 'date' => $row->tanggal]);
            $request->shift = $row->shift_name;
            $request->created_at = ($row->requested_at ?? null) ?: ($row->created_at ?? now());
            $request->save();
            $this->bump('request shift');
        }
    }

    private function importKrs(): void
    {
        $days = array_flip(IndonesianCalendar::DAYS);
        foreach ($this->rows('krs') as $row) {
            $employeeId = $this->employeeMap[$row->employee_id] ?? null;
            if (! $employeeId || ! isset($days[$row->hari])) {
                continue;
            }
            KrsEntry::firstOrCreate([
                'employee_id' => $employeeId,
                'day_of_week' => $days[$row->hari],
                'start_time' => substr((string) $row->jam_mulai, 0, 5),
                'end_time' => substr((string) $row->jam_selesai, 0, 5),
            ], ['course' => $row->mata_kuliah ?? null]);
            $this->bump('KRS');
        }
    }

    private function importSchedule(): void
    {
        $rows = $this->rows('schedule');
        if ($rows->isEmpty()) {
            return;
        }

        $range = [$rows->min('tanggal'), $rows->max('tanggal')];
        ScheduleSlot::whereBetween('date', $range)->delete();

        $now = now();
        $rows->chunk(500)->each(function (Collection $chunk) use ($now) {
            $insert = $chunk
                ->filter(fn ($r) => isset($this->outletMap[$r->outlet_id]) && $this->shiftIdFor($this->outletMap[$r->outlet_id], $r->shift_name))
                ->map(fn ($r) => [
                    'outlet_id' => $this->outletMap[$r->outlet_id],
                    'outlet_shift_id' => $this->shiftIdFor($this->outletMap[$r->outlet_id], $r->shift_name),
                    'date' => $r->tanggal,
                    'employee_id' => $r->employee_id ? ($this->employeeMap[$r->employee_id] ?? null) : null,
                    'status' => ($r->employee_id ? ScheduleSlotStatus::Filled : ScheduleSlotStatus::Empty)->value,
                    'note' => $r->note ?? null,
                    'adjusted_by' => $r->updated_by ?? null,
                    'created_at' => $r->generated_at ?? $now,
                    'updated_at' => $r->updated_at ?? $now,
                ])->values()->all();
            ScheduleSlot::insert($insert);
            $this->bump('slot jadwal', count($insert));
        });
    }

    private function importNotes(): void
    {
        $rows = $this->rows('generation_notes');
        if ($rows->isEmpty()) {
            return;
        }

        ScheduleNote::whereBetween('date', [$rows->min('tanggal'), $rows->max('tanggal')])->delete();
        $rows->chunk(500)->each(function (Collection $chunk) {
            $insert = $chunk->map(fn ($r) => [
                'date' => $r->tanggal,
                'outlet_id' => $r->outlet_id ? ($this->outletMap[$r->outlet_id] ?? null) : null,
                'employee_id' => $r->employee_id ? ($this->employeeMap[$r->employee_id] ?? null) : null,
                'type' => (ScheduleNoteType::tryFrom($r->note_type) ?? ScheduleNoteType::RequestUnfulfilled)->value,
                'message' => mb_substr((string) $r->message, 0, 255),
                'created_at' => $r->created_at ?? now(),
            ])->values()->all();
            ScheduleNote::insert($insert);
            $this->bump('catatan generate', count($insert));
        });
    }

    private function importVisibility(): void
    {
        foreach ($this->rows('schedule_visibility') as $row) {
            ScheduleVisibility::updateOrCreate(
                ['year' => (int) $row->year, 'month' => (int) $row->month],
                ['mode' => VisibilityMode::tryFrom($row->mode) ?? VisibilityMode::Full, 'date_from' => $row->date_from, 'date_to' => $row->date_to],
            );
            $this->bump('visibilitas bulan');
        }
    }

    private function importSettings(): void
    {
        $quota = $this->rows('settings')->firstWhere('setting_key', 'libur_capacity_per_day');
        if ($quota && (int) $quota->value > 0) {
            Setting::put(Setting::LEAVE_QUOTA_PER_DAY, (string) (int) $quota->value);
            $this->bump('pengaturan');
        }

        if ($pending = $this->rows('pin_change_requests')->where('status', 'pending')->count()) {
            $this->warn("{$pending} pengajuan ganti PIN yang masih pending tidak dipindahkan (format hash lama).");
        }
    }

    /**
     * @return Collection<int, object>
     */
    private function rows(string $table): Collection
    {
        if (! $this->legacy->getSchemaBuilder()->hasTable($table)) {
            return collect();
        }

        return $this->legacy->table($table)->orderBy(match ($table) {
            'settings' => 'setting_key',
            'schedule_visibility' => 'year',
            default => 'id',
        })->get();
    }

    private function shiftIdFor(int $outletId, string $name): ?int
    {
        return $this->shiftMap["{$outletId}|{$name}"] ??= OutletShift::where('outlet_id', $outletId)->where('name', $name)->value('id');
    }

    private function bump(string $key, int $by = 1): void
    {
        $this->stats[$key] = ($this->stats[$key] ?? 0) + $by;
    }
}

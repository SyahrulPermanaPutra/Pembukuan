<?php

namespace App\Models;

use App\Enums\OutletRole;
use App\Services\Jadwal\ScheduleEditor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Karyawan outlet. Satu tabel untuk semua modul:
 * - Kasir: nama karyawan yang mengisi pembukuan
 * - Jadwal: request shift, penempatan, KRS, pemetaan tim
 * - Absensi: login dengan kode + PIN dari HP sendiri (guard "employee")
 *
 * Fulltime  : terikat 1 outlet tetap (outlet_id), otomatis mengisi shift outlet itu tiap hari.
 * Parttime  : tanpa outlet tetap; ditempatkan saat generate berdasarkan team_outlet_id.
 */
class Employee extends Authenticatable
{
    use HasFactory;

    /** Kolom yang dipakai sebagai "password" oleh guard employee. */
    protected $authPasswordName = 'pin';

    protected $fillable = [
        'business_line_id', 'station_id', 'code', 'employee_number', 'name', 'position', 'pin', 'outlet_id', 'is_fulltime', 'is_active',
        'team_outlet_id', 'secondary_outlet_id',
        'meal_allowance_per_shift', 'monthly_salary', 'monthly_days_off', 'fixed_allowance', 'fixed_allowance_label',
        'birth_place', 'birth_date', 'domicile', 'phone', 'email', 'latitude', 'longitude',
    ];

    protected $hidden = ['pin', 'remember_token'];

    protected function casts(): array
    {
        return [
            'pin' => 'hashed',
            'is_active' => 'boolean',
            'is_fulltime' => 'boolean',
            'meal_allowance_per_shift' => 'integer',
            'monthly_salary' => 'integer',
            'monthly_days_off' => 'integer',
            'fixed_allowance' => 'integer',
            'birth_date' => 'date',
            'latitude' => 'float',
            'longitude' => 'float',
            'locked_until' => 'datetime',
            'pin_is_default' => 'boolean',
            'business_line_id' => 'integer',
            'station_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Karyawan tanpa lini bisnis = lini bawaan (Degan).
        static::creating(function (Employee $employee) {
            $employee->business_line_id ??= BusinessLine::defaultId();
        });

        // PIN diganti (Atur PIN admin / pengajuan ganti PIN disetujui) → bukan lagi PIN bawaan seeder.
        static::saving(function (Employee $employee) {
            if ($employee->isDirty('pin') && ! $employee->isDirty('pin_is_default')) {
                $employee->pin_is_default = false;
            }
        });

        // Dinonaktifkan (berhenti kerja) → lepas dari jadwal yang sudah digenerate mulai hari ini.
        static::updated(function (Employee $employee) {
            if ($employee->wasChanged('is_active') && ! $employee->is_active) {
                app(ScheduleEditor::class)->releaseFutureSlots($employee);
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForLine(Builder $query, BusinessLine|int $line): Builder
    {
        return $query->where('business_line_id', $line instanceof BusinessLine ? $line->id : $line);
    }

    public function businessLine(): BelongsTo
    {
        return $this->belongsTo(BusinessLine::class);
    }

    /**
     * Stasiun kerja (hanya lini berstasiun, mis. Bar / Kitchen di cafe).
     */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    /**
     * Outlet tetap (hanya bermakna untuk karyawan fulltime).
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function teamOutlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'team_outlet_id');
    }

    public function secondaryOutlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'secondary_outlet_id');
    }

    /**
     * Outlet yang stoknya menjadi tanggung jawab karyawan ini (= PIC outlet tersebut).
     */
    public function stockOutlets(): BelongsToMany
    {
        return $this->belongsToMany(Outlet::class, 'employee_outlet_roles')
            ->wherePivot('role', OutletRole::StockKeeper->value)
            ->withPivotValue('role', OutletRole::StockKeeper->value)
            ->withTimestamps();
    }

    public function isStockKeeperAt(Outlet|int $outlet): bool
    {
        $outletId = $outlet instanceof Outlet ? $outlet->id : $outlet;

        return $this->stockOutlets()->whereKey($outletId)->exists();
    }

    /**
     * Outlet tempat karyawan bertugas hari ini: jadwal hari ini → outlet tetap → tim utama.
     */
    public function currentOutletId(): ?int
    {
        return $this->scheduleSlots()->where('date', today()->toDateString())->value('outlet_id')
            ?? $this->outlet_id
            ?? $this->team_outlet_id;
    }

    public function payrollPayments(): HasMany
    {
        return $this->hasMany(PayrollPayment::class);
    }

    public function shiftRequests(): HasMany
    {
        return $this->hasMany(ShiftRequest::class);
    }

    public function scheduleSlots(): HasMany
    {
        return $this->hasMany(ScheduleSlot::class);
    }

    public function krsEntries(): HasMany
    {
        return $this->hasMany(KrsEntry::class)->orderBy('day_of_week')->orderBy('start_time');
    }

    public function pinChangeRequests(): HasMany
    {
        return $this->hasMany(PinChangeRequest::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Shift kerja yang dikonfirmasi PIN saat rekap pembukuan (dasar gaji).
     */
    public function recapShifts(): HasMany
    {
        return $this->hasMany(BookkeepingEntryEmployee::class);
    }

    public function shiftChangeRequests(): HasMany
    {
        return $this->hasMany(ShiftChangeRequest::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_until?->isFuture() ?? false;
    }

    /**
     * Karyawan parttime yang belum masuk tim mana pun tidak akan dijadwalkan.
     */
    public function isMapped(): bool
    {
        return $this->is_fulltime || $this->team_outlet_id !== null || $this->secondary_outlet_id !== null;
    }
}

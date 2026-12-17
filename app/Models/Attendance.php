<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * Satu absen (masuk atau pulang) seorang karyawan pada satu shift outlet, dari HP.
 * Dicatat oleh App\Services\Absensi\AttendanceRecorder.
 */
class Attendance extends Model
{
    protected $fillable = [
        'employee_id', 'outlet_id', 'outlet_shift_id', 'original_outlet_shift_id', 'work_date', 'schedule_slot_id', 'type', 'recorded_at',
        'original_recorded_at', 'late_minutes', 'early_minutes', 'latitude', 'longitude', 'accuracy_m', 'distance_m',
        'is_flagged', 'flag_reason', 'review_status', 'reviewed_by', 'reviewed_at', 'review_note',
        'corrected_by', 'corrected_at', 'correction_note', 'cancelled_at', 'photo_path', 'ip', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'type' => AttendanceType::class,
            'work_date' => DateOnly::class,
            'recorded_at' => 'datetime',
            'original_recorded_at' => 'datetime',
            'review_status' => AttendanceReviewStatus::class,
            'reviewed_at' => 'datetime',
            'corrected_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'late_minutes' => 'integer',
            'early_minutes' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'integer',
            'distance_m' => 'integer',
            'is_flagged' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Absen yang dihapus (mis. absen masuk yang dibatalkan lalu diulang) tidak meninggalkan foto yatim.
        static::deleted(fn (Attendance $a) => self::deletePhoto($a->photo_path));
    }

    public static function deletePhoto(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(config('absensi.photo_disk'))->delete($path);
        }
    }

    /**
     * Alamat foto bukti absen untuk panel admin (hanya bisa dibuka akun panel), null bila tidak ada foto.
     */
    public function photoUrl(): ?string
    {
        return $this->photo_path ? route('attendances.photo', $this) : null;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function outletShift(): BelongsTo
    {
        return $this->belongsTo(OutletShift::class);
    }

    /**
     * Shift yang dipilih karyawan sebelum admin memperbaiki "salah pilih shift" (null = tidak pernah dipindah).
     */
    public function originalOutletShift(): BelongsTo
    {
        return $this->belongsTo(OutletShift::class, 'original_outlet_shift_id');
    }

    public function scheduleSlot(): BelongsTo
    {
        return $this->belongsTo(ScheduleSlot::class);
    }

    /**
     * Lembur dadakan yang diajukan bersama absen pulang ini (bila ada).
     */
    public function overtime(): HasOne
    {
        return $this->hasOne(OvertimeRequest::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }

    public function scopeFlagged(Builder $query): Builder
    {
        return $query->where('is_flagged', true);
    }

    /**
     * Absen yang tidak dibatalkan karyawan (dibatalkan = salah pilih outlet, diabaikan di semua hitungan).
     */
    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function isRejected(): bool
    {
        return $this->review_status === AttendanceReviewStatus::Rejected;
    }

    public function isCorrected(): bool
    {
        return $this->corrected_at !== null;
    }

    /**
     * Ringkasan koreksi admin untuk karyawan & panel: "shift dikoreksi admin (asli Pagi)", "jam dikoreksi admin (asli 09:30)", "diisi admin".
     */
    public function correctionLabel(): ?string
    {
        if (! $this->isCorrected()) {
            return null;
        }
        $parts = array_filter([
            $this->original_outlet_shift_id ? 'shift dikoreksi admin (asli '.($this->originalOutletShift?->label ?? '?').')' : null,
            $this->original_recorded_at ? 'jam dikoreksi admin (asli '.$this->original_recorded_at->format('H:i').')' : null,
        ]);

        return $parts ? implode(' · ', $parts) : 'diisi admin';
    }

    /**
     * "Telat 12 menit" / "Pulang 30 menit lebih awal" / null bila tepat waktu.
     */
    public function timingLabel(): ?string
    {
        return match (true) {
            $this->late_minutes !== null => "Telat {$this->late_minutes} menit",
            $this->early_minutes !== null => "Pulang {$this->early_minutes} menit lebih awal",
            default => null,
        };
    }
}

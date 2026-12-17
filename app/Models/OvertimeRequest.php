<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\OvertimeStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lembur dadakan yang diajukan karyawan saat absen pulang (siapa yang menyuruh + alasan).
 * Dibuat lewat AttendanceRecorder::record, diputuskan owner lewat OvertimeReview.
 */
class OvertimeRequest extends Model
{
    protected $fillable = [
        'attendance_id', 'employee_id', 'outlet_id', 'outlet_shift_id', 'work_date', 'minutes',
        'ordered_by', 'reason', 'status', 'approved_minutes', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => DateOnly::class,
            'minutes' => 'integer',
            'approved_minutes' => 'integer',
            'status' => OvertimeStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', OvertimeStatus::Pending);
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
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

    public function orderer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Mis. "1 jam 30 mnt" / "45 mnt".
     */
    public static function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return trim(($h ? "{$h} jam " : '').($m || ! $h ? "{$m} mnt" : ''));
    }
}

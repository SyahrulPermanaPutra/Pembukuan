<?php

namespace App\Models;

use App\Enums\AttendanceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan absensi (fondasi). Alur yang direncanakan: lihat App\Services\Absensi.
 */
class Attendance extends Model
{
    protected $fillable = [
        'employee_id', 'outlet_id', 'schedule_slot_id', 'type', 'recorded_at',
        'latitude', 'longitude', 'accuracy_m', 'distance_m', 'qr_window',
        'is_flagged', 'flag_reason', 'ip', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'type' => AttendanceType::class,
            'recorded_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'is_flagged' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function scheduleSlot(): BelongsTo
    {
        return $this->belongsTo(ScheduleSlot::class);
    }
}

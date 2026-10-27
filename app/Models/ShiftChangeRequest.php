<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ShiftChangeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan perubahan jadwal di luar jendela request (termasuk libur dadakan).
 * Tidak mengubah jadwal sampai disetujui admin atau PIC.
 */
class ShiftChangeRequest extends Model
{
    protected $fillable = [
        'employee_id', 'date', 'requested_shift', 'reason', 'status', 'substitute_employee_id',
        'decided_by_type', 'decided_by_id', 'decision_note', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'status' => ShiftChangeStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function substitute(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'substitute_employee_id');
    }

    public function isPending(): bool
    {
        return $this->status === ShiftChangeStatus::Pending;
    }

    public function isLeave(): bool
    {
        return $this->requested_shift === ShiftRequest::LEAVE;
    }
}

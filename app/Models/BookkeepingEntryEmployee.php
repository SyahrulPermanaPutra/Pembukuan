<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu petugas pada satu rekap pembukuan, dikonfirmasi kode + PIN.
 * Satu baris = satu shift kerja yang dibayar di modul Gaji.
 */
class BookkeepingEntryEmployee extends Model
{
    protected $fillable = [
        'bookkeeping_entry_id', 'employee_id', 'outlet_shift_id', 'work_date',
        'schedule_slot_id', 'is_scheduled', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => DateOnly::class,
            'is_scheduled' => 'boolean',
            'confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Petugas shift pada tanggal yang gajinya sudah dibayar tidak boleh berubah.
        static::saving(fn (self $p) => PayrollPayment::ensureUnlocked(PayrollPayment::lineOfEmployee($p->employee_id), $p->exists ? $p->getOriginal('work_date') : null, $p->work_date));
        static::deleting(fn (self $p) => PayrollPayment::ensureUnlocked(PayrollPayment::lineOfEmployee($p->getOriginal('employee_id')), $p->getOriginal('work_date')));
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(BookkeepingEntry::class, 'bookkeeping_entry_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function outletShift(): BelongsTo
    {
        return $this->belongsTo(OutletShift::class);
    }

    public function scheduleSlot(): BelongsTo
    {
        return $this->belongsTo(ScheduleSlot::class);
    }
}

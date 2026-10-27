<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ScheduleSlotStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu slot orang pada (outlet, tanggal, shift). Slot tanpa employee_id = kosong.
 */
class ScheduleSlot extends Model
{
    protected $fillable = ['outlet_id', 'outlet_shift_id', 'date', 'employee_id', 'status', 'note', 'adjusted_by'];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'status' => ScheduleSlotStatus::class,
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function outletShift(): BelongsTo
    {
        return $this->belongsTo(OutletShift::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function scopeOnDate(Builder $query, string $date): Builder
    {
        return $query->where('date', $date);
    }

    /**
     * Slot dengan nama shift tertentu (pagi/sore/middle) di outlet mana pun.
     */
    public function scopeForShiftName(Builder $query, string $name): Builder
    {
        return $query->whereHas('outletShift', fn (Builder $q) => $q->where('name', $name));
    }
}

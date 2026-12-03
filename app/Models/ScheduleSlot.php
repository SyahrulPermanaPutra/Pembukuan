<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ScheduleSlotStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu slot orang pada (outlet, tanggal, shift[, stasiun]). Slot tanpa employee_id = kosong.
 * Lembur sebelum/sesudah shift (menit) diisi admin; absensi & tampilan jadwal ikut menyesuaikan.
 */
class ScheduleSlot extends Model
{
    protected $fillable = ['outlet_id', 'outlet_shift_id', 'station_id', 'date', 'employee_id', 'overtime_before_minutes', 'overtime_after_minutes', 'status', 'note', 'adjusted_by'];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'status' => ScheduleSlotStatus::class,
            'overtime_before_minutes' => 'integer',
            'overtime_after_minutes' => 'integer',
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

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Jam kerja slot ini: jam shift, dimajukan lembur sebelum & dimundurkan lembur sesudah.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function window(): array
    {
        [$start, $end] = $this->outletShift->windowOn($this->date);

        return [
            $start->subMinutes((int) $this->overtime_before_minutes),
            $end->addMinutes((int) $this->overtime_after_minutes),
        ];
    }

    public function hasOvertime(): bool
    {
        return $this->overtime_before_minutes > 0 || $this->overtime_after_minutes > 0;
    }

    /**
     * Kode tampilan ala spreadsheet: "M4+1" (lembur 1 jam sesudah), "1+OP" (1 jam sebelum).
     */
    public function displayCode(): string
    {
        return self::formatCode($this->outletShift->name, (int) $this->overtime_before_minutes, (int) $this->overtime_after_minutes);
    }

    public static function formatCode(string $shift, int $beforeMinutes, int $afterMinutes): string
    {
        $hours = fn (int $m) => str_replace('.', ',', (string) round($m / 60, 2));

        return ($beforeMinutes > 0 ? $hours($beforeMinutes).'+' : '').$shift.($afterMinutes > 0 ? '+'.$hours($afterMinutes) : '');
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

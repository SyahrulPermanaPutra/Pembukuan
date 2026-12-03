<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kebutuhan orang satu stasiun di satu shift outlet (hari biasa / Sabtu-Minggu).
 * Hanya dipakai lini berstasiun; kapasitas shift biasa tidak dipakai di sana.
 */
class OutletShiftStation extends Model
{
    protected $fillable = ['outlet_shift_id', 'station_id', 'weekday_capacity', 'weekend_capacity'];

    protected function casts(): array
    {
        return [
            'weekday_capacity' => 'integer',
            'weekend_capacity' => 'integer',
        ];
    }

    public function outletShift(): BelongsTo
    {
        return $this->belongsTo(OutletShift::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function capacityOn(CarbonInterface $day): int
    {
        return $day->isWeekend() ? $this->weekend_capacity : $this->weekday_capacity;
    }
}

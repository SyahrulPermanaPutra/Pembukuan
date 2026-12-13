<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Total orang satu stasiun per hari di satu outlet (hari biasa / Sabtu-Minggu), lini berstasiun.
 * Shift tiap orang mengikuti request-nya; minimal per shift diatur di OutletShiftStation.
 */
class OutletStationNeed extends Model
{
    protected $fillable = ['outlet_id', 'station_id', 'weekday_need', 'weekend_need'];

    protected function casts(): array
    {
        return [
            'weekday_need' => 'integer',
            'weekend_need' => 'integer',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function needOn(CarbonInterface $day): int
    {
        return $day->isWeekend() ? $this->weekend_need : $this->weekday_need;
    }
}

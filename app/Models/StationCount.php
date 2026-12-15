<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Hitung sisa barang satu stasiun pada satu hari kerja (sekali per stasiun per hari). Dibuat lewat StationStock::submit.
 */
class StationCount extends Model
{
    protected $fillable = ['outlet_id', 'station_id', 'count_date', 'employee_id'];

    protected function casts(): array
    {
        return ['count_date' => DateOnly::class];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StationCountItem::class);
    }
}

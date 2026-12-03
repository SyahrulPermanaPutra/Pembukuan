<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ScheduleNoteType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleNote extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['date', 'outlet_id', 'employee_id', 'type', 'message'];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'type' => ScheduleNoteType::class,
        ];
    }

    /**
     * Catatan milik satu lini bisnis: outletnya, atau (bila tanpa outlet) karyawannya di lini itu.
     */
    public function scopeForLine(Builder $query, BusinessLine|int $line): Builder
    {
        $lineId = $line instanceof BusinessLine ? $line->id : $line;

        return $query->where(fn (Builder $q) => $q
            ->whereIn('outlet_id', Outlet::query()->select('id')->where('business_line_id', $lineId))
            ->orWhere(fn (Builder $q) => $q->whereNull('outlet_id')
                ->whereIn('employee_id', Employee::query()->select('id')->where('business_line_id', $lineId))));
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public static function log(string $date, ScheduleNoteType $type, string $message, ?int $outletId = null, ?int $employeeId = null): self
    {
        return static::create([
            'date' => $date,
            'type' => $type,
            'message' => mb_substr($message, 0, 255),
            'outlet_id' => $outletId,
            'employee_id' => $employeeId,
        ]);
    }
}

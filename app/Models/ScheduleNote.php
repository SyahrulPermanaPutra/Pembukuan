<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ScheduleNoteType;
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

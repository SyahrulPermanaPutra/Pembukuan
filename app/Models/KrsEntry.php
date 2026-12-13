<?php

namespace App\Models;

use App\Support\IndonesianCalendar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu jadwal kuliah mingguan karyawan (KRS).
 */
class KrsEntry extends Model
{
    protected $fillable = ['employee_id', 'day_of_week', 'start_time', 'end_time', 'course', 'is_strict'];

    protected function casts(): array
    {
        return ['day_of_week' => 'integer', 'is_strict' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function dayName(): string
    {
        return IndonesianCalendar::dayName($this->day_of_week);
    }

    public function startsAt(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    public function endsAt(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }
}

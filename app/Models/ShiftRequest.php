<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Request shift karyawan untuk satu tanggal. created_at = waktu pengajuan
 * (dipakai untuk antrean kuota libur).
 */
class ShiftRequest extends Model
{
    /** Nilai kolom shift untuk request libur. */
    public const LEAVE = 'libur';

    protected $fillable = ['employee_id', 'date', 'shift'];

    protected function casts(): array
    {
        return ['date' => DateOnly::class];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function isLeave(): bool
    {
        return $this->shift === self::LEAVE;
    }
}

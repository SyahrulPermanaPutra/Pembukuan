<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Request shift karyawan untuk satu tanggal. created_at = waktu pengajuan
 * (dipakai untuk antrean kuota libur).
 * Lini berstasiun (cafe) boleh memilih beberapa shift sekaligus: kolom shift = "OP,M1,M2"
 * (artinya bisa di salah satunya). Libur selalu berdiri sendiri.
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

    /**
     * @return list<string>
     */
    public function shifts(): array
    {
        return self::split($this->shift);
    }

    /**
     * Apakah request ini mencakup shift tersebut (satu pilihan atau salah satu dari beberapa).
     */
    public function includes(string $shift): bool
    {
        return in_array($shift, $this->shifts(), true);
    }

    /**
     * @return list<string>
     */
    public static function split(?string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn (string $s) => $s !== ''));
    }

    /**
     * Teks tampilan: "OP / M1 / M2".
     */
    public function label(): string
    {
        return implode(' / ', $this->shifts());
    }
}

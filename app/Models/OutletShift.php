<?php

namespace App\Models;

use App\Enums\ShiftFillMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Konfigurasi satu shift di satu outlet: jam, kapasitas, dan cara pengisian.
 * Acuan tunggal "shift" untuk Jadwal (schedule_slots), Kasir (bookkeeping_entries),
 * Gaji, dan Absensi.
 */
class OutletShift extends Model
{
    /** Nilai recap_opens_before_end_minutes untuk "rekap boleh sejak shift mulai". */
    public const RECAP_FROM_START = 1440;

    protected $fillable = ['outlet_id', 'name', 'label', 'start_time', 'end_time', 'capacity', 'fill_mode', 'requires_recap', 'recap_opens_before_end_minutes', 'sort_order'];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'sort_order' => 'integer',
            'fill_mode' => ShiftFillMode::class,
            'requires_recap' => 'boolean',
            'recap_opens_before_end_minutes' => 'integer',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /**
     * Kebutuhan orang per stasiun (lini berstasiun saja).
     */
    public function stationCapacities(): HasMany
    {
        return $this->hasMany(OutletShiftStation::class);
    }

    /**
     * Berapa menit sebelum shift selesai rekap pembukuan boleh dikirim (diatur per shift di
     * Outlet → Shift; kosong = default KASIR_RECAP_OPENS_BEFORE_END_MINUTES).
     */
    /**
     * Pilihan jam buka rekap di panel (menit sebelum shift selesai).
     *
     * @return array<int, string>
     */
    public static function recapOpeningOptions(): array
    {
        return [
            30 => '30 menit sebelum shift selesai',
            60 => '1 jam sebelum shift selesai',
            90 => '1,5 jam sebelum shift selesai',
            120 => '2 jam sebelum shift selesai',
            180 => '3 jam sebelum shift selesai',
            self::RECAP_FROM_START => 'Sejak shift mulai',
        ];
    }

    public function recapOpeningLabel(): string
    {
        $minutes = $this->recapOpensBeforeEndMinutes();
        $label = self::recapOpeningOptions()[$minutes] ?? "{$minutes} menit sebelum shift selesai";

        return $this->recap_opens_before_end_minutes === null ? "Default ({$label})" : $label;
    }

    public function recapOpensBeforeEndMinutes(): int
    {
        return $this->recap_opens_before_end_minutes ?? (int) config('kasir.recap_opens_before_end_minutes');
    }

    /**
     * Jam dalam format HH:MM (kolom time di MySQL mengembalikan HH:MM:SS).
     */
    /**
     * Sudah dipakai jadwal atau rekap pembukuan (tidak boleh dihapus).
     */
    public function isInUse(): bool
    {
        return ScheduleSlot::where('outlet_shift_id', $this->id)->exists()
            || BookkeepingEntry::where('outlet_shift_id', $this->id)->exists()
            || BookkeepingEntryEmployee::where('outlet_shift_id', $this->id)->exists();
    }

    public function startsAt(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    public function endsAt(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }

    /**
     * Shift yang berakhir lewat tengah malam (mis. 16:00–00:30).
     */
    public function crossesMidnight(): bool
    {
        return $this->endsAt() <= $this->startsAt();
    }

    /**
     * Rentang jam dalam menit sejak 00:00; selesai <= mulai berarti keesokan harinya (> 1440).
     *
     * @return array{0: int, 1: int}
     */
    public static function minuteRange(string $start, string $end): array
    {
        [$from, $to] = array_map(function (string $time) {
            [$h, $m] = array_map('intval', explode(':', $time));

            return $h * 60 + $m;
        }, [$start, $end]);

        return [$from, $to <= $from ? $to + 1440 : $to];
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function minutes(): array
    {
        return self::minuteRange($this->startsAt(), $this->endsAt());
    }

    /**
     * Waktu mulai & selesai shift untuk tanggal kerja tertentu (tanggal saat shift dimulai).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function windowOn(CarbonInterface $workDate): array
    {
        $day = CarbonImmutable::parse($workDate->toDateString(), $workDate->getTimezone());
        $start = $day->setTimeFromTimeString($this->startsAt());
        $end = $day->setTimeFromTimeString($this->endsAt());

        return [$start, $this->crossesMidnight() ? $end->addDay() : $end];
    }
}

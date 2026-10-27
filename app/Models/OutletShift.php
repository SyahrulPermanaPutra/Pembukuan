<?php

namespace App\Models;

use App\Enums\ShiftFillMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Konfigurasi satu shift di satu outlet: jam, kapasitas, dan cara pengisian.
 * Acuan tunggal "shift" untuk Jadwal (schedule_slots), Kasir (bookkeeping_entries),
 * Gaji, dan Absensi.
 */
class OutletShift extends Model
{
    protected $fillable = ['outlet_id', 'name', 'label', 'start_time', 'end_time', 'capacity', 'fill_mode', 'requires_recap', 'sort_order'];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'sort_order' => 'integer',
            'fill_mode' => ShiftFillMode::class,
            'requires_recap' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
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

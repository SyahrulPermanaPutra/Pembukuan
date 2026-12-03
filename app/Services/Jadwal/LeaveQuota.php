<?php

namespace App\Services\Jadwal;

use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\ShiftRequest;

/**
 * Kuota libur harian TOTAL semua outlet satu lini bisnis (siapa cepat dia dapat).
 *
 * - Kuota = Setting `jadwal.leave_quota_per_day` (lini Degan) / `...{kode lini}` (lini lain),
 *   diatur di Generate Jadwal. Kosong = tanpa batas.
 * - Dihitung dari seluruh karyawan aktif lini itu (semua tim/outlet, termasuk fulltime).
 * - Dicek saat karyawan menyimpan request (ShiftRequestService) dan sekali lagi saat generate
 *   (ScheduleGenerator), misalnya bila kuota diturunkan setelah request masuk.
 */
class LeaveQuota
{
    private BusinessLine $line;

    public function __construct(BusinessLine|int|null $line = null)
    {
        $this->line = BusinessLine::resolve($line);
    }

    public static function teamOf(Employee $employee): ?int
    {
        return $employee->team_outlet_id ?? $employee->outlet_id;
    }

    public function quota(): ?int
    {
        return Setting::leaveQuotaPerDay($this->line);
    }

    /**
     * Jumlah request libur karyawan aktif per tanggal.
     *
     * @param  list<string>  $dates
     * @return array<string, int> 'Y-m-d' => jumlah
     */
    public function taken(array $dates, ?int $exceptEmployeeId = null): array
    {
        if ($dates === []) {
            return [];
        }

        return ShiftRequest::query()
            ->where('shift', ShiftRequest::LEAVE)
            ->whereIn('date', $dates)
            ->when($exceptEmployeeId, fn ($q) => $q->where('employee_id', '!=', $exceptEmployeeId))
            ->whereHas('employee', fn ($q) => $q->active()->forLine($this->line))
            ->get(['date'])
            ->countBy(fn (ShiftRequest $r) => $r->date->toDateString())
            ->all();
    }

    /**
     * Pisahkan antrean libur satu tanggal (urut waktu pengajuan) menjadi diterima & ditolak.
     *
     * @param  list<ShiftRequest>  $queue
     * @return array{0: list<ShiftRequest>, 1: list<array{request: ShiftRequest, quota: int}>}
     */
    public function split(array $queue): array
    {
        $quota = $this->quota();
        if ($quota === null) {
            return [$queue, []];
        }

        $rejected = array_map(fn (ShiftRequest $r) => ['request' => $r, 'quota' => $quota], array_slice($queue, $quota));

        return [array_slice($queue, 0, $quota), $rejected];
    }
}

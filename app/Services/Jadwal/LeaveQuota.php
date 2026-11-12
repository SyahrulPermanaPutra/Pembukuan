<?php

namespace App\Services\Jadwal;

use App\Models\Employee;
use App\Models\Outlet;
use App\Models\Setting;
use App\Models\ShiftRequest;
use Illuminate\Support\Collection;

/**
 * Kuota libur harian per tim outlet (siapa cepat dia dapat).
 *
 * - Tim karyawan = outlet tim utamanya (`team_outlet_id`, fulltime = outlet tetapnya).
 * - Kuota = `outlets.leave_quota_per_day`, atau kuota default (Setting `jadwal.leave_quota_per_day`)
 *   bila outlet tidak punya kuota sendiri. Keduanya kosong = tanpa batas.
 * - Dicek saat karyawan menyimpan request (ShiftRequestService) dan sekali lagi saat generate
 *   (ScheduleGenerator), misalnya bila kuota diturunkan setelah request masuk.
 * - Karyawan tanpa tim memakai kuota default, dihitung bersama sesama karyawan tanpa tim.
 */
class LeaveQuota
{
    /** @var array<int, ?int>|null outlet_id => kuota */
    private ?array $outletQuotas = null;

    public static function teamOf(Employee $employee): ?int
    {
        return $employee->team_outlet_id ?? $employee->outlet_id;
    }

    public function quotaFor(?int $outletId): ?int
    {
        $this->outletQuotas ??= Outlet::query()->pluck('leave_quota_per_day', 'id')
            ->map(fn ($q) => $q !== null && (int) $q > 0 ? (int) $q : null)->all();

        return ($outletId !== null ? ($this->outletQuotas[$outletId] ?? null) : null) ?? Setting::leaveQuotaPerDay();
    }

    /**
     * Jumlah request libur per tanggal dari karyawan aktif satu tim.
     *
     * @param  list<string>  $dates
     * @return array<string, int> 'Y-m-d' => jumlah
     */
    public function taken(?int $teamOutletId, array $dates, ?int $exceptEmployeeId = null): array
    {
        if ($dates === []) {
            return [];
        }

        return ShiftRequest::query()
            ->where('shift', ShiftRequest::LEAVE)
            ->whereIn('date', $dates)
            ->when($exceptEmployeeId, fn ($q) => $q->where('employee_id', '!=', $exceptEmployeeId))
            ->whereHas('employee', fn ($q) => $q->active()->where(fn ($q) => $teamOutletId === null
                ? $q->whereNull('team_outlet_id')->whereNull('outlet_id')
                : $q->where('team_outlet_id', $teamOutletId)->orWhere(fn ($q) => $q->whereNull('team_outlet_id')->where('outlet_id', $teamOutletId))))
            ->get(['date'])
            ->countBy(fn (ShiftRequest $r) => $r->date->toDateString())
            ->all();
    }

    /**
     * Pisahkan antrean libur satu tanggal (urut waktu pengajuan) menjadi diterima & ditolak per tim.
     *
     * @param  list<ShiftRequest>  $queue
     * @param  Collection<int, Employee>  $employees  keyed by id
     * @return array{0: list<ShiftRequest>, 1: list<array{request: ShiftRequest, quota: int}>}
     */
    public function split(array $queue, Collection $employees): array
    {
        $accepted = [];
        $rejected = [];
        $used = [];
        foreach ($queue as $request) {
            $team = self::teamOf($employees[$request->employee_id]);
            $quota = $this->quotaFor($team);
            $key = $team ?? 0;
            if ($quota !== null && ($used[$key] ?? 0) >= $quota) {
                $rejected[] = ['request' => $request, 'quota' => $quota];

                continue;
            }
            $used[$key] = ($used[$key] ?? 0) + 1;
            $accepted[] = $request;
        }

        return [$accepted, $rejected];
    }
}

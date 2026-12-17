<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\PinRequestStatus;
use App\Enums\ShiftChangeStatus;
use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Models\RequestPeriod;
use App\Models\ScheduleSlot;
use App\Models\ScheduleVisibility;
use App\Models\StationCount;
use App\Services\Absensi\AttendanceRecorder;
use App\Services\Kasir\RecapShiftResolver;
use App\Services\Stok\CountSchedule;
use App\Services\Stok\StationStock;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Beranda portal karyawan ("Hari ini"): shift hari ini beserta status absen & rekap,
 * jadwal 7 hari ke depan (hanya yang sudah dipublikasikan admin), jendela request bulan depan,
 * pengajuan yang menunggu, dan pengingat opname untuk penanggung jawab stok.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, AttendanceRecorder $recorder, RecapShiftResolver $recaps, CountSchedule $counts): View
    {
        $employee = $request->user('employee');
        $shifts = $recorder->openShifts($employee);

        // Status rekap shift-shift itu (per outlet, sekali query per outlet).
        $recapStatus = [];
        foreach (collect($shifts)->pluck('outlet')->unique('id') as $outlet) {
            foreach ($recaps->shiftStatuses($outlet) as $s) {
                $recapStatus[$s['shift']->id.'|'.$s['date']] = $s;
            }
        }

        $visibility = [];
        $upcoming = ScheduleSlot::query()->with('outletShift.outlet')
            ->where('employee_id', $employee->id)
            ->whereBetween('date', [today()->addDay()->toDateString(), today()->addDays(7)->toDateString()])
            ->orderBy('date')->get()
            ->filter(function (ScheduleSlot $slot) use (&$visibility, $employee) {
                $key = $slot->date->format('Y-m');
                $visibility[$key] ??= ScheduleVisibility::forMonth($slot->date->year, $slot->date->month, $employee->business_line_id);

                return $visibility[$key]->allows($slot->date->toDateString());
            })
            ->values();

        $next = now()->addMonthNoOverflow();

        return view('karyawan.dashboard', [
            'employee' => $employee,
            'shifts' => $shifts,
            'recapStatus' => $recapStatus,
            'upcoming' => $upcoming,
            'nextMonth' => $next,
            'nextPeriod' => RequestPeriod::forMonth($next->year, $next->month, $employee->business_line_id),
            'pendingChanges' => $employee->shiftChangeRequests()->where('status', ShiftChangeStatus::Pending)->count(),
            'pendingPin' => $employee->pinChangeRequests()->where('status', PinRequestStatus::Pending)->exists(),
            'countDue' => $employee->stockOutlets()->get()
                ->filter(fn (Outlet $o) => $counts->isOpen($o) && ! $counts->isDone($o))->values(),
            // Karyawan stasiun yang shift CL hari ini: ingatkan hitung sisa bila stasiunnya belum dihitung.
            'stationCountDue' => $employee->station_id !== null && collect($shifts)->contains(fn (array $s) => $s['shift']->name === 'CL'
                && ! StationCount::where('station_id', $employee->station_id)->where('count_date', $s['date'])->exists())
                && app(StationStock::class)->itemsToCount($employee)->isNotEmpty(),
        ]);
    }
}

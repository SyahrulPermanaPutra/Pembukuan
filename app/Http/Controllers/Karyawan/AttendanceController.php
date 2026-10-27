<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\AttendanceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Karyawan\StoreAttendanceRequest;
use App\Models\Attendance;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Services\Absensi\AttendanceRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Absen masuk & pulang dari HP karyawan. Shift diambil dari jadwal; absen tanpa jadwal
 * (mis. menggantikan teman) tetap bisa, tetapi ditandai untuk ditinjau admin.
 */
class AttendanceController extends Controller
{
    public function index(Request $request, AttendanceRecorder $recorder): View
    {
        $employee = $request->user('employee');
        $outlets = Outlet::active()->ordered()->get(['id', 'name']);
        $outletId = $request->integer('outlet') ?: $employee->currentOutletId();
        $outlet = $outlets->firstWhere('id', $outletId) ?? $outlets->first();
        $active = $recorder->activeCheckIn($employee);

        return view('karyawan.attendance', [
            'employee' => $employee,
            'shifts' => $recorder->openShifts($employee),
            'outlets' => $outlets,
            'outlet' => $outlet,
            'unscheduled' => $outlet ? $recorder->unscheduledShifts($employee, $outlet) : [],
            'activeCheckInMessage' => $active ? $recorder->activeCheckInMessage($active) : null,
            'history' => Attendance::query()->with(['outlet:id,name', 'outletShift:id,label'])
                ->where('employee_id', $employee->id)->latest('recorded_at')->limit(14)->get(),
        ]);
    }

    public function store(StoreAttendanceRequest $request, AttendanceRecorder $recorder): RedirectResponse
    {
        [$shiftId, $date] = $request->shiftKey();
        $shift = OutletShift::with('outlet')->findOrFail($shiftId);
        $type = AttendanceType::from($request->validated('type'));

        $attendance = $recorder->record(
            $request->user('employee'), $type, $shift, $date,
            $request->location(), $request->ip(), $request->userAgent(),
        );

        $message = "Absen {$type->label()} {$shift->label} {$shift->outlet->name} tercatat pukul {$attendance->recorded_at->format('H:i')}.";

        return redirect()->route('karyawan.attendance.index')
            ->with('status', $message)
            ->with('details', array_values(array_filter([
                $attendance->timingLabel(),
                $attendance->is_flagged ? 'Akan ditinjau admin: '.$attendance->flag_reason : null,
            ])) ?: null);
    }
}

<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\AttendanceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Karyawan\StoreAttendanceRequest;
use App\Models\Attendance;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\OvertimeRequest;
use App\Services\Absensi\AttendanceRecorder;
use App\Services\Absensi\OvertimeReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Absen masuk & pulang dari HP karyawan. Shift diambil dari jadwal; absen tanpa jadwal
 * (mis. menggantikan teman) tetap bisa, tetapi ditandai untuk ditinjau admin.
 */
class AttendanceController extends Controller
{
    public function index(Request $request, AttendanceRecorder $recorder, OvertimeReview $overtime): View
    {
        $employee = $request->user('employee');
        $outlets = Outlet::active()->forLine($employee->business_line_id)->ordered()->get(['id', 'name']);
        $outletId = $request->integer('outlet') ?: $employee->currentOutletId();
        $outlet = $outlets->firstWhere('id', $outletId) ?? $outlets->first();
        $active = $recorder->activeCheckIn($employee);

        return view('karyawan.attendance', [
            'employee' => $employee,
            'photoRequired' => (bool) config('absensi.photo_required'),
            'needsCheckOut' => $recorder->requiresCheckOut($employee),
            'overtimeOrderers' => $recorder->requiresCheckOut($employee) ? $overtime->ordererOptions($employee) : [],
            'shifts' => $recorder->openShifts($employee),
            'outlets' => $outlets,
            'outlet' => $outlet,
            'unscheduled' => $outlet ? $recorder->unscheduledShifts($employee, $outlet) : [],
            'activeCheckInMessage' => $active ? $recorder->activeCheckInMessage($active) : null,
            'history' => Attendance::query()->with(['outlet:id,name', 'outletShift:id,label', 'originalOutletShift:id,label', 'overtime'])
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
            $request->location(), $request->ip(), $request->userAgent(), photo: $request->file('photo'), overtime: $request->overtime(),
        );

        $message = "Absen {$type->label()} {$shift->label} {$shift->outlet->name} tercatat pukul {$attendance->recorded_at->format('H:i')}.";
        if ($type === AttendanceType::CheckIn) {
            $message .= ' Salah pilih outlet? Batalkan dalam '.config('absensi.cancel_window_minutes').' menit.';
        }

        return redirect()->route('karyawan.attendance.index')
            ->with('status', $message)
            ->with('details', array_values(array_filter([
                $attendance->timingLabel(),
                $attendance->overtime ? 'Lembur '.OvertimeRequest::duration($attendance->overtime->minutes).' menunggu persetujuan owner.' : null,
                $attendance->is_flagged ? 'Akan ditinjau admin: '.$attendance->flag_reason : null,
            ])) ?: null);
    }

    /**
     * Batalkan absen masuk sendiri (salah pilih outlet), lalu absen ulang di shift yang benar.
     */
    public function cancel(Request $request, Attendance $attendance, AttendanceRecorder $recorder): RedirectResponse
    {
        $recorder->cancel($request->user('employee'), $attendance);

        return redirect()->route('karyawan.attendance.index')
            ->with('status', "Absen masuk {$attendance->outletShift->label} {$attendance->outlet->name} dibatalkan. Silakan absen di shift yang benar.");
    }
}

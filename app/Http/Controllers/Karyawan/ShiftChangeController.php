<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Models\ShiftChangeRequest;
use App\Services\Jadwal\ShiftChangeService;
use App\Services\Jadwal\ShiftRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pengajuan perubahan jadwal dari karyawan (libur/shift dadakan). Diputuskan admin di panel.
 */
class ShiftChangeController extends Controller
{
    public function store(Request $request, ShiftChangeService $service): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'requested_shift' => ['required', Rule::in(ShiftRequestService::choices($request->user('employee')->business_line_id))],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [], ['date' => 'tanggal', 'requested_shift' => 'pilihan', 'reason' => 'alasan']);

        $service->submit($request->user('employee'), $data['date'], $data['requested_shift'], $data['reason']);

        return back()->with('status', 'Pengajuan perubahan terkirim. Jadwal berubah setelah disetujui admin.');
    }

    public function destroy(Request $request, ShiftChangeRequest $shiftChangeRequest, ShiftChangeService $service): RedirectResponse
    {
        $service->cancel($shiftChangeRequest, $request->user('employee'));

        return back()->with('status', 'Pengajuan dibatalkan.');
    }
}

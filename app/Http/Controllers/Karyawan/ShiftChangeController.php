<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\ShiftChangeStatus;
use App\Http\Controllers\Controller;
use App\Models\ShiftChangeRequest;
use App\Services\Jadwal\ShiftChangeService;
use App\Services\Jadwal\ShiftRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pengajuan perubahan jadwal (karyawan) dan persetujuannya oleh PIC tim.
 */
class ShiftChangeController extends Controller
{
    public function store(Request $request, ShiftChangeService $service): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'requested_shift' => ['required', Rule::in(ShiftRequestService::choices())],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [], ['date' => 'tanggal', 'requested_shift' => 'pilihan', 'reason' => 'alasan']);

        $service->submit($request->user('employee'), $data['date'], $data['requested_shift'], $data['reason']);

        return back()->with('status', 'Pengajuan perubahan terkirim. Jadwal berubah setelah disetujui admin/PIC.');
    }

    public function destroy(Request $request, ShiftChangeRequest $shiftChangeRequest, ShiftChangeService $service): RedirectResponse
    {
        $service->cancel($shiftChangeRequest, $request->user('employee'));

        return back()->with('status', 'Pengajuan dibatalkan.');
    }

    /**
     * Daftar pengajuan anggota tim PIC yang menunggu keputusan.
     */
    public function teamIndex(Request $request, ShiftChangeService $service): View
    {
        $pic = $request->user('employee');
        $pending = ShiftChangeRequest::query()
            ->with('employee')
            ->where('status', ShiftChangeStatus::Pending)
            ->where('employee_id', '!=', $pic->id)
            ->whereHas('employee', fn ($q) => $q->where('team_outlet_id', $pic->team_outlet_id))
            ->orderBy('date')
            ->get();

        return view('karyawan.team-changes', [
            'pending' => $pending,
            'suggestions' => $pending->mapWithKeys(fn (ShiftChangeRequest $r) => [$r->id => $service->suggestedSubstitute($r)]),
        ]);
    }

    public function decide(Request $request, ShiftChangeRequest $shiftChangeRequest, ShiftChangeService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $pic = $request->user('employee');
        abort_unless($service->canDecide($pic, $shiftChangeRequest), 403);

        if ($data['decision'] === 'approve') {
            $service->approve($shiftChangeRequest, $pic, null, $data['note'] ?? null);
        } else {
            $service->reject($shiftChangeRequest, $pic, $data['note'] ?? null);
        }

        return back()->with('status', 'Keputusan disimpan.');
    }
}

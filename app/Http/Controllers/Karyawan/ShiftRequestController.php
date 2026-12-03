<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Karyawan\UpdateShiftRequestsRequest;
use App\Models\BusinessLine;
use App\Models\RequestPeriod;
use App\Models\ShiftRequest;
use App\Services\Jadwal\ShiftRequestService;
use App\Support\IndonesianCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kalender request shift bulanan karyawan (hanya selama jendela request dibuka), per lini bisnis karyawan.
 * Lini berstasiun: beberapa shift per tanggal + isi cepat dari pola mingguan.
 */
class ShiftRequestController extends Controller
{
    public function edit(Request $request, ShiftRequestService $service): View
    {
        $employee = $request->user('employee');
        $line = BusinessLine::resolve($employee->business_line_id);
        [$year, $month] = $this->period($request);

        $start = IndonesianCalendar::monthStart($year, $month);
        $range = [$start->toDateString(), $start->endOfMonth()->toDateString()];

        $selected = $employee->shiftRequests()->whereBetween('date', $range)->get()
            ->mapWithKeys(fn (ShiftRequest $r) => [$r->date->toDateString() => $r->shifts()]);
        $generated = $service->generatedDates($year, $month, $line);
        $editable = $service->editableDates($year, $month, null, $line);
        $leave = $service->leaveUsage($year, $month, $line);

        $days = [];
        for ($day = $start; $day->month === $month; $day = $day->addDay()) {
            $date = $day->toDateString();
            $days[] = [
                'date' => $date,
                'day' => $day->day,
                'dayName' => IndonesianCalendar::dayName($day->dayOfWeekIso),
                'weekend' => $day->isWeekend(),
                'dow' => $day->dayOfWeekIso,
                'selected' => $selected[$date] ?? [],
                'generated' => isset($generated[$date]),
                'editable' => isset($editable[$date]),
                'leaveTaken' => $leave['taken'][$date] ?? 0,
            ];
        }

        return view('karyawan.requests', [
            'employee' => $employee->load('outlet'),
            'shifts' => $shifts = ShiftRequestService::requestableShifts($line),
            'choices' => [...$shifts->pluck('name')->all(), ShiftRequest::LEAVE],
            'multiple' => $line->usesStations(),
            'days' => $days,
            'year' => $year,
            'month' => $month,
            'requestPeriod' => RequestPeriod::forMonth($year, $month, $line),
            'hasEditable' => $editable !== [],
            'leaveQuota' => $leave['quota'],
            'changeRequests' => $employee->shiftChangeRequests()->with('substitute:id,code')
                ->whereBetween('date', $range)->latest()->get(),
        ]);
    }

    public function update(UpdateShiftRequestsRequest $request, ShiftRequestService $service): RedirectResponse
    {
        $year = $request->integer('year');
        $month = $request->integer('month');

        $changed = $service->saveMonth($request->user('employee'), $year, $month, $request->choices());

        return redirect()->route('karyawan.requests', compact('year', 'month'))
            ->with('status', $changed ? "Request jadwal disimpan ({$changed} tanggal diubah)." : 'Tidak ada perubahan.');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        return [min(max($year, now()->year - 1), now()->year + 1), min(max($month, 1), 12)];
    }
}

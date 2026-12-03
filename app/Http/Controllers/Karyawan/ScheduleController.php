<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\VisibilityMode;
use App\Http\Controllers\Controller;
use App\Models\BusinessLine;
use App\Models\ScheduleVisibility;
use App\Services\Jadwal\ScheduleMatrix;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Jadwal bulanan semua outlet lini bisnis karyawan, dengan sel milik karyawan ditandai.
 * Lini berstasiun (cafe) tampil per karyawan × tanggal. Mengikuti visibilitas yang dipublikasikan admin.
 */
class ScheduleController extends Controller
{
    public function __invoke(Request $request, ScheduleMatrix $matrix): View
    {
        $employee = $request->user('employee');
        $line = BusinessLine::resolve($employee->business_line_id);
        $year = min(max((int) $request->query('year', now()->year), 2020), 2100);
        $month = min(max((int) $request->query('month', now()->month), 1), 12);
        $visibility = ScheduleVisibility::forMonth($year, $month, $line);

        $range = $visibility->mode === VisibilityMode::Range
            ? [$visibility->date_from?->toDateString(), $visibility->date_to?->toDateString()]
            : [null, null];
        $hidden = $visibility->mode === VisibilityMode::Hidden;
        $roster = ! $hidden && $line->usesStations() ? $matrix->roster($line, $year, $month, ...$range) : null;
        $grid = ! $hidden && ! $roster ? $matrix->build($year, $month, null, $range[0], $range[1], $line) : null;

        return view('karyawan.schedule', [
            'employee' => $employee,
            'visibility' => $visibility,
            'grid' => $grid,
            'roster' => $roster,
            'year' => $year,
            'month' => $month,
        ]);
    }
}

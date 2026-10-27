<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\VisibilityMode;
use App\Http\Controllers\Controller;
use App\Models\ScheduleVisibility;
use App\Services\Jadwal\ScheduleMatrix;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Jadwal bulanan semua outlet, dengan sel milik karyawan ditandai.
 * Mengikuti pengaturan visibilitas yang dipublikasikan admin.
 */
class ScheduleController extends Controller
{
    public function __invoke(Request $request, ScheduleMatrix $matrix): View
    {
        $year = min(max((int) $request->query('year', now()->year), 2020), 2100);
        $month = min(max((int) $request->query('month', now()->month), 1), 12);
        $visibility = ScheduleVisibility::forMonth($year, $month);

        $grid = $visibility->mode === VisibilityMode::Hidden
            ? null
            : $matrix->build($year, $month, null,
                $visibility->mode === VisibilityMode::Range ? $visibility->date_from?->toDateString() : null,
                $visibility->mode === VisibilityMode::Range ? $visibility->date_to?->toDateString() : null);

        return view('karyawan.schedule', [
            'employee' => $request->user('employee'),
            'visibility' => $visibility,
            'grid' => $grid,
            'year' => $year,
            'month' => $month,
        ]);
    }
}

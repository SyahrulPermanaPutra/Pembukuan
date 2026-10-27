<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Services\Jadwal\ScheduleCsvExporter;
use App\Services\Jadwal\ScheduleMatrix;
use App\Support\IndonesianCalendar;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tampilan lihat-saja jadwal semua outlet untuk PIC (tidak terikat visibilitas).
 */
class PicScheduleController extends Controller
{
    public function show(Request $request, ScheduleMatrix $matrix): View
    {
        $filters = $this->filters($request);

        return view('karyawan.pic-schedule', $filters + [
            'grid' => $matrix->build($filters['year'], $filters['month'], $filters['outletId'], $filters['from'], $filters['to']),
            'outlets' => Outlet::active()->ordered()->get(['id', 'name']),
            'presets' => IndonesianCalendar::weekPresets($filters['year'], $filters['month']),
        ]);
    }

    public function export(Request $request, ScheduleCsvExporter $exporter): StreamedResponse
    {
        $f = $this->filters($request);

        return $exporter->download($f['year'], $f['month'], $f['outletId'], $f['from'], $f['to']);
    }

    /**
     * @return array{year: int, month: int, outletId: ?int, from: ?string, to: ?string}
     */
    private function filters(Request $request): array
    {
        return [
            'year' => min(max((int) $request->query('year', now()->year), 2020), 2100),
            'month' => min(max((int) $request->query('month', now()->month), 1), 12),
            'outletId' => $request->integer('outlet_id') ?: null,
            'from' => $this->dateOrNull($request->query('date_from')),
            'to' => $this->dateOrNull($request->query('date_to')),
        ];
    }

    /**
     * Terima hanya format Y-m-d yang valid; selain itu diabaikan (tampil seluruh bulan).
     */
    private function dateOrNull(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
            ? $value
            : null;
    }
}

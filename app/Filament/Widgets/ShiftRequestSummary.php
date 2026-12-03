<?php

namespace App\Filament\Widgets;

use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\ShiftRequest;
use App\Services\Jadwal\ShiftRequestService;
use App\Support\IndonesianCalendar;
use Filament\Widgets\Widget;

/**
 * Ringkasan request shift per karyawan untuk satu bulan (tanggal diringkas, mis. "3, 5-7").
 */
class ShiftRequestSummary extends Widget
{
    protected string $view = 'filament.widgets.shift-request-summary';

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public int $year;

    public int $month;

    /** Lini bisnis yang ditampilkan (kosong = lini bawaan). */
    public ?string $lineId = null;

    public function mount(): void
    {
        $next = now()->addMonthNoOverflow();
        $this->year = $next->year;
        $this->month = $next->month;
    }

    protected function getViewData(): array
    {
        $start = IndonesianCalendar::monthStart($this->year, $this->month);
        $line = BusinessLine::resolve((int) $this->lineId ?: null);
        $byEmployee = ShiftRequest::query()
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->get(['employee_id', 'date', 'shift'])
            ->groupBy('employee_id');

        $columns = ShiftRequestService::choices($line);

        $rows = Employee::active()->forLine($line)->orderByDesc('is_fulltime')->orderBy('code')->get(['id', 'code', 'name', 'is_fulltime'])
            ->map(function (Employee $e) use ($byEmployee, $columns) {
                $requests = $byEmployee->get($e->id, collect());

                return [
                    'employee' => $e,
                    'total' => $requests->count(),
                    'days' => collect($columns)->mapWithKeys(fn (string $shift) => [
                        $shift => IndonesianCalendar::compressDays($requests->filter(fn (ShiftRequest $r) => $r->includes($shift))->map(fn ($r) => $r->date->day)),
                    ]),
                ];
            });

        return [
            'rows' => $rows,
            'columns' => $columns,
            'lines' => BusinessLine::options(),
            'withoutRequest' => $rows->where('total', 0)->where('employee.is_fulltime', false)->count(),
        ];
    }
}

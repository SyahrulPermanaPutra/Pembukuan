<?php

namespace App\Filament\Widgets;

use App\Enums\StandardShift;
use App\Models\Employee;
use App\Models\ShiftRequest;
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

    public function mount(): void
    {
        $next = now()->addMonthNoOverflow();
        $this->year = $next->year;
        $this->month = $next->month;
    }

    protected function getViewData(): array
    {
        $start = IndonesianCalendar::monthStart($this->year, $this->month);
        $byEmployee = ShiftRequest::query()
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->get(['employee_id', 'date', 'shift'])
            ->groupBy('employee_id');

        $columns = [...array_column(StandardShift::cases(), 'value'), ShiftRequest::LEAVE];

        $rows = Employee::active()->orderByDesc('is_fulltime')->orderBy('code')->get(['id', 'code', 'name', 'is_fulltime'])
            ->map(function (Employee $e) use ($byEmployee, $columns) {
                $requests = $byEmployee->get($e->id, collect());

                return [
                    'employee' => $e,
                    'total' => $requests->count(),
                    'days' => collect($columns)->mapWithKeys(fn (string $shift) => [
                        $shift => IndonesianCalendar::compressDays($requests->where('shift', $shift)->map(fn ($r) => $r->date->day)),
                    ]),
                ];
            });

        return [
            'rows' => $rows,
            'columns' => $columns,
            'withoutRequest' => $rows->where('total', 0)->where('employee.is_fulltime', false)->count(),
        ];
    }
}

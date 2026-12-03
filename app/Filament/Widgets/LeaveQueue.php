<?php

namespace App\Filament\Widgets;

use App\Models\Employee;
use App\Models\Outlet;
use App\Models\ShiftRequest;
use App\Services\Jadwal\LeaveQuota;
use App\Support\IndonesianCalendar;
use Filament\Widgets\Widget;

/**
 * Antrean request libur per tanggal: siapa yang mengajukan lebih dulu (created_at) dan
 * apakah masih masuk kuota libur total semua outlet (aturan sama dengan generate, lihat LeaveQuota::split).
 */
class LeaveQueue extends Widget
{
    protected string $view = 'filament.widgets.leave-queue';

    protected static ?int $sort = 4;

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
        $employees = Employee::active()->get(['id', 'code', 'name', 'team_outlet_id', 'outlet_id'])->keyBy('id');
        $teams = Outlet::query()->pluck('name', 'id');
        $quota = new LeaveQuota;

        $days = ShiftRequest::query()
            ->where('shift', ShiftRequest::LEAVE)
            ->whereIn('employee_id', $employees->keys())
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->orderBy('date')->orderBy('created_at')->orderBy('id')
            ->get()
            ->groupBy(fn (ShiftRequest $r) => $r->date->toDateString())
            ->map(function ($queue) use ($employees, $teams, $quota) {
                $limit = $quota->quota();

                return $queue->values()->map(fn (ShiftRequest $r, int $i) => [
                    'no' => $i + 1,
                    'team' => $teams[LeaveQuota::teamOf($employees[$r->employee_id])] ?? 'Tanpa tim',
                    'quota' => $limit,
                    'employee' => $employees[$r->employee_id],
                    'at' => $r->created_at,
                    'rejected' => $limit !== null && $i >= $limit,
                ]);
            });

        return ['days' => $days];
    }
}

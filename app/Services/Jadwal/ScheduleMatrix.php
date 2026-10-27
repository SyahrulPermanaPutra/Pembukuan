<?php

namespace App\Services\Jadwal;

use App\Models\Employee;
use App\Models\Outlet;
use App\Models\ScheduleSlot;
use App\Models\ShiftRequest;
use App\Support\IndonesianCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Menyusun data grid jadwal ala spreadsheet (port dari build_schedule_matrix).
 * Dipakai bersama oleh panel admin, tampilan PIC, dan jadwal karyawan.
 */
class ScheduleMatrix
{
    private const PALETTE = [
        '#e11d48', '#2563eb', '#059669', '#d97706', '#7c3aed',
        '#0891b2', '#be123c', '#4d7c0f', '#c026d3', '#0f766e',
        '#b45309', '#4338ca', '#65a30d', '#db2777', '#1d4ed8',
        '#ca8a04', '#9333ea', '#0d9488', '#dc2626', '#2dd4bf',
    ];

    /**
     * @return array{
     *     outlets: Collection<int, Outlet>,
     *     columns: list<array{outlet: Outlet, shifts: list<array{id: int, name: string, label: string, width: int}>, width: int}>,
     *     rows: list<array{date: string, day: int, dayName: string, weekend: bool, cells: list<list<list<array{code: ?string, employee_id: ?int, edited: bool, note: ?string}>>>, off: list<array{code: string, employee_id: int, type: string}>}>,
     *     colors: array<string, string>,
     *     hasData: bool,
     *     from: string,
     *     to: string,
     * }
     */
    public function build(int $year, int $month, ?int $outletId = null, ?string $from = null, ?string $to = null): array
    {
        [$startDay, $endDay, $from, $to] = IndonesianCalendar::clampRange($year, $month, $from, $to);

        $outlets = Outlet::active()->ordered()->with('shifts')
            ->when($outletId, fn ($q) => $q->whereKey($outletId))
            ->get();

        $slots = ScheduleSlot::query()
            ->with('employee:id,code')
            ->whereBetween('date', [$from, $to])
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
            ->orderBy('id')
            ->get();

        /** @var array<string, list<array{code: ?string, employee_id: ?int, edited: bool, note: ?string}>> $byKey */
        $byKey = [];
        foreach ($slots as $slot) {
            $byKey[$slot->outlet_id.'|'.$slot->date->toDateString().'|'.$slot->outlet_shift_id][] = [
                'code' => $slot->employee?->code,
                'employee_id' => $slot->employee_id,
                'edited' => $slot->adjusted_by !== null,
                'note' => $slot->note,
            ];
        }

        // Lebar kolom = kapasitas, atau lebih bila ada slot tambahan, supaya header tetap sejajar.
        $columns = [];
        foreach ($outlets as $outlet) {
            $shiftColumns = [];
            foreach ($outlet->shifts as $shift) {
                $width = $shift->capacity;
                for ($d = $startDay; $d <= $endDay; $d++) {
                    $width = max($width, count($byKey[$outlet->id.'|'.sprintf('%04d-%02d-%02d', $year, $month, $d).'|'.$shift->id] ?? []));
                }
                $shiftColumns[] = ['id' => $shift->id, 'name' => $shift->name, 'label' => str_replace('Shift ', '', $shift->label), 'width' => $width];
            }
            $columns[] = ['outlet' => $outlet, 'shifts' => $shiftColumns, 'width' => array_sum(array_column($shiftColumns, 'width'))];
        }

        $offByDate = $this->offEmployees($from, $to, $outletId === null);
        $empty = ['code' => null, 'employee_id' => null, 'edited' => false, 'note' => null];

        $rows = [];
        for ($d = $startDay; $d <= $endDay; $d++) {
            $day = IndonesianCalendar::monthStart($year, $month)->setDay($d);
            $date = $day->toDateString();
            $cells = [];
            foreach ($columns as $column) {
                $shiftCells = [];
                foreach ($column['shifts'] as $shift) {
                    $filled = $byKey[$column['outlet']->id.'|'.$date.'|'.$shift['id']] ?? [];
                    $shiftCells[] = array_pad($filled, $shift['width'], $empty);
                }
                $cells[] = $shiftCells;
            }

            $rows[] = [
                'date' => $date,
                'day' => $d,
                'dayName' => mb_substr(IndonesianCalendar::dayName($day->dayOfWeekIso), 0, 3),
                'weekend' => $day->isWeekend(),
                'cells' => $cells,
                'off' => $offByDate[$date] ?? [],
            ];
        }

        $colors = Employee::query()->pluck('code')->mapWithKeys(fn (string $code) => [$code => self::colorFor($code)])->all();

        return [
            'outlets' => $outlets,
            'columns' => $columns,
            'rows' => $rows,
            'colors' => $colors,
            'hasData' => $slots->isNotEmpty(),
            'from' => $from,
            'to' => $to,
        ];
    }

    /**
     * Karyawan yang tidak bekerja per tanggal: 'libur' (request libur) atau
     * 'unassigned' (tidak dapat slot). Hanya relevan bila semua outlet ditampilkan.
     *
     * @return array<string, list<array{code: string, employee_id: int, type: string}>>
     */
    private function offEmployees(string $from, string $to, bool $allOutlets): array
    {
        if (! $allOutlets) {
            return [];
        }

        $employees = Employee::active()->orderByDesc('is_fulltime')->orderBy('code')->get(['id', 'code']);
        $working = ScheduleSlot::query()->whereBetween('date', [$from, $to])->whereNotNull('employee_id')->get(['date', 'employee_id'])
            ->mapWithKeys(fn ($s) => [$s->date->toDateString().'|'.$s->employee_id => true]);
        $leave = ShiftRequest::query()->whereBetween('date', [$from, $to])->where('shift', ShiftRequest::LEAVE)->get(['date', 'employee_id'])
            ->mapWithKeys(fn ($r) => [$r->date->toDateString().'|'.$r->employee_id => true]);

        if ($working->isEmpty()) {
            return [];
        }

        $result = [];
        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            foreach ($employees as $e) {
                if (! $working->has($date.'|'.$e->id)) {
                    $result[$date][] = ['code' => $e->code, 'employee_id' => $e->id, 'type' => $leave->has($date.'|'.$e->id) ? 'libur' : 'unassigned'];
                }
            }
        }

        return $result;
    }

    public static function colorFor(?string $code): string
    {
        if (! $code) {
            return '#94a3b8';
        }

        return self::PALETTE[array_sum(array_map('ord', str_split($code))) % count(self::PALETTE)];
    }
}

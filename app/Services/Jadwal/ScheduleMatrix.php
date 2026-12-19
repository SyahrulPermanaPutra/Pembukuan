<?php

namespace App\Services\Jadwal;

use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\ScheduleSlot;
use App\Models\ShiftRequest;
use App\Support\IndonesianCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Menyusun data grid jadwal ala spreadsheet (port dari build_schedule_matrix).
 * Dipakai bersama oleh panel admin dan jadwal karyawan.
 * build() = outlet × shift (lini biasa); roster() = karyawan per stasiun × tanggal (lini berstasiun / cafe).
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
     *     rows: list<array{date: string, day: int, dayName: string, weekend: bool, cells: list<list<list<array{id: ?int, code: ?string, employee_id: ?int, edited: bool, note: ?string, conflict: ?string}>>>, off: list<array{code: string, employee_id: int, type: string}>}>,
     *     colors: array<string, string>,
     *     hasData: bool,
     *     from: string,
     *     to: string,
     * }
     */
    public function build(int $year, int $month, ?int $outletId = null, ?string $from = null, ?string $to = null, BusinessLine|int|null $line = null): array
    {
        [$startDay, $endDay, $from, $to] = IndonesianCalendar::clampRange($year, $month, $from, $to);
        $line = BusinessLine::resolve($line);

        $outlets = Outlet::active()->forLine($line)->ordered()->with('shifts')
            ->when($outletId, fn ($q) => $q->whereKey($outletId))
            ->get();

        $slots = ScheduleSlot::query()
            ->with('employee:id,code')
            ->whereBetween('date', [$from, $to])
            ->whereIn('outlet_id', $outlets->modelKeys())
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
            ->orderBy('id')
            ->get();

        // Request karyawan yang ditempatkan, untuk menandai slot yang tidak sesuai request (libur / shift lain).
        $requests = ShiftRequest::query()->whereBetween('date', [$from, $to])
            ->whereIn('employee_id', $slots->pluck('employee_id')->filter()->unique()->all())
            ->get()->keyBy(fn (ShiftRequest $r) => $r->date->toDateString().'|'.$r->employee_id);
        $shiftNames = $outlets->flatMap->shifts->pluck('name', 'id');

        /** @var array<string, list<array{code: ?string, employee_id: ?int, edited: bool, note: ?string, conflict: ?string}>> $byKey */
        $byKey = [];
        foreach ($slots as $slot) {
            $date = $slot->date->toDateString();
            $request = $slot->employee_id ? $requests->get($date.'|'.$slot->employee_id) : null;
            $byKey[$slot->outlet_id.'|'.$date.'|'.$slot->outlet_shift_id][] = [
                'id' => $slot->id,
                'code' => $slot->employee?->code,
                'employee_id' => $slot->employee_id,
                'edited' => $slot->adjusted_by !== null,
                'note' => $slot->note,
                'conflict' => $request && ! $request->includes((string) $shiftNames->get($slot->outlet_shift_id))
                    ? 'Request: '.($request->isLeave() ? 'LIBUR' : ucwords($request->label()))
                    : null,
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

        $offByDate = $this->offEmployees($from, $to, $outletId === null, $line);
        $empty = ['id' => null, 'code' => null, 'employee_id' => null, 'edited' => false, 'note' => null, 'conflict' => null];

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
    private function offEmployees(string $from, string $to, bool $allOutlets, BusinessLine $line): array
    {
        if (! $allOutlets) {
            return [];
        }

        $employees = Employee::active()->forLine($line)->orderByDesc('is_fulltime')->orderBy('code')->get(['id', 'code']);
        $working = ScheduleSlot::query()->whereBetween('date', [$from, $to])->whereNotNull('employee_id')
            ->whereIn('employee_id', $employees->modelKeys())->get(['date', 'employee_id'])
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

    /** Warna kode shift ala spreadsheet cafe, menurut urutan shift (OP, M1, M2, M3, M4, CL, N, Split, PP, PM). */
    private const SHIFT_PALETTE = [
        '#93c47d', '#f6b26b', '#ffd966', '#ff00ff', '#7f4f24',
        '#3d85c6', '#20124d', '#ffff00', '#b6d7a8', '#9fc5e8',
    ];

    /**
     * Grid ala spreadsheet cafe: baris karyawan dikelompokkan per stasiun, kolom tanggal, isi kode shift
     * ("M4+1" = lembur) atau X (tidak masuk). Baris "Belum terisi" per stasiun = slot kosong.
     *
     * @return array{
     *     dates: list<array{date: string, day: int, dayName: string, weekend: bool}>,
     *     groups: list<array{station: string, rows: list<array{employee: Employee, cells: array<string, list<string>>, total: int}>, empty: array<string, list<string>>}>,
     *     shiftColors: array<string, array{bg: string, fg: string}>,
     *     hasData: bool,
     *     generated: array<string, true>,
     *     from: string,
     *     to: string,
     * }
     */
    public function roster(BusinessLine $line, int $year, int $month, ?string $from = null, ?string $to = null): array
    {
        [$startDay, $endDay, $from, $to] = IndonesianCalendar::clampRange($year, $month, $from, $to);

        $dates = [];
        for ($d = $startDay; $d <= $endDay; $d++) {
            $day = IndonesianCalendar::monthStart($year, $month)->setDay($d);
            $dates[] = ['date' => $day->toDateString(), 'day' => $d, 'dayName' => mb_substr(IndonesianCalendar::dayName($day->dayOfWeekIso), 0, 3), 'weekend' => $day->isWeekend()];
        }

        $slots = ScheduleSlot::query()->with('outletShift')
            ->whereBetween('date', [$from, $to])
            ->whereIn('outlet_id', Outlet::query()->select('id')->where('business_line_id', $line->id))
            ->get()
            ->sortBy(fn (ScheduleSlot $s) => sprintf('%03d|%010d', $s->outletShift->sort_order, $s->id));

        $cells = $empty = $generated = [];
        foreach ($slots as $slot) {
            $date = $slot->date->toDateString();
            $generated[$date] = true;
            if ($slot->employee_id) {
                $cells[$slot->employee_id][$date][] = $slot->displayCode();
            } else {
                $empty[$slot->station_id ?? 0][$date][] = $slot->outletShift->name;
            }
        }

        $employees = Employee::active()->forLine($line)->orderBy('code')->get()->groupBy(fn (Employee $e) => $e->station_id ?? 0);
        $stations = $line->stations()->get()->map(fn ($s) => [$s->id, $s->name])->push([0, 'Tanpa stasiun']);

        $groups = [];
        foreach ($stations as [$stationId, $name]) {
            $rows = ($employees[$stationId] ?? collect())->map(fn (Employee $e) => [
                'employee' => $e,
                'cells' => $cells[$e->id] ?? [],
                'total' => array_sum(array_map('count', $cells[$e->id] ?? [])),
            ])->values()->all();
            if ($rows !== [] || isset($empty[$stationId])) {
                $groups[] = ['station' => $name, 'rows' => $rows, 'empty' => $empty[$stationId] ?? []];
            }
        }

        $shiftColors = [];
        $names = Outlet::query()->where('business_line_id', $line->id)->with('shifts')->get()
            ->flatMap(fn (Outlet $o) => $o->shifts)->sortBy('sort_order')->pluck('name')->unique()->values();
        foreach ($names as $i => $name) {
            $bg = self::SHIFT_PALETTE[$i % count(self::SHIFT_PALETTE)];
            $shiftColors[$name] = ['bg' => $bg, 'fg' => self::isDark($bg) ? '#ffffff' : '#111827'];
        }

        return [
            'dates' => $dates,
            'groups' => $groups,
            'shiftColors' => $shiftColors,
            'hasData' => $slots->isNotEmpty(),
            'generated' => $generated,
            'from' => $from,
            'to' => $to,
        ];
    }

    private static function isDark(string $hex): bool
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) < 140;
    }

    public static function colorFor(?string $code): string
    {
        if (! $code) {
            return '#94a3b8';
        }

        return self::PALETTE[array_sum(array_map('ord', str_split($code))) % count(self::PALETTE)];
    }
}

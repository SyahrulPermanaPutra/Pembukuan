<?php

namespace App\Services\Jadwal;

use App\Models\BusinessLine;
use App\Models\Outlet;
use App\Models\ScheduleSlot;
use App\Support\IndonesianCalendar;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ScheduleCsvExporter
{
    public function download(int $year, int $month, ?int $outletId = null, ?string $from = null, ?string $to = null, ?BusinessLine $line = null): StreamedResponse
    {
        [$startDay, $endDay, $from, $to] = IndonesianCalendar::clampRange($year, $month, $from, $to);
        $line = BusinessLine::resolve($line);

        $slots = ScheduleSlot::query()
            ->with(['outlet:id,name,sort_order', 'outletShift', 'station:id,name', 'employee:id,code,name'])
            ->whereBetween('date', [$from, $to])
            ->whereIn('outlet_id', Outlet::query()->select('id')->where('business_line_id', $line->id))
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
            ->get()
            ->sortBy(fn (ScheduleSlot $s) => sprintf('%s|%05d|%03d|%010d',
                $s->date->toDateString(), $s->outlet->sort_order, $s->outletShift->sort_order, $s->id));

        $filename = sprintf('jadwal_%04d-%02d', $year, $month).($line->isDefault() ? '' : '_'.$line->code);
        if ($startDay !== 1 || $endDay !== IndonesianCalendar::daysInMonth($year, $month)) {
            $filename .= sprintf('_tgl%02d-%02d', $startDay, $endDay);
        }
        if ($outletId && $outlet = Outlet::find($outletId)) {
            $filename .= '_'.Str::slug($outlet->name, '_');
        }

        return response()->streamDownload(function () use ($slots) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Tanggal', 'Outlet', 'Stasiun', 'Shift', 'Jam Masuk', 'Jam Pulang', 'Kode Karyawan', 'Nama Karyawan', 'Status', 'Catatan']);
            foreach ($slots as $slot) {
                [$start, $end] = $slot->window();
                fputcsv($out, array_map(self::safeCell(...), [
                    $slot->date->toDateString(),
                    $slot->outlet->name,
                    $slot->station?->name ?? '',
                    $slot->displayCode() === $slot->outletShift->name ? $slot->outletShift->label : $slot->outletShift->label.' ('.$slot->displayCode().')',
                    $start->format('H:i'),
                    $end->format('H:i'),
                    $slot->employee?->code ?? '- KOSONG -',
                    $slot->employee?->name ?? '',
                    $slot->status->value,
                    $slot->note ?? '',
                ]));
            }
            fclose($out);
        }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Cegah formula injection: teks dari pengguna (mis. nama "=HYPERLINK(...)") tidak boleh
     * dibaca Excel sebagai formula, jadi sel yang diawali = + - @ tab/CR diberi awalan '.
     */
    public static function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}

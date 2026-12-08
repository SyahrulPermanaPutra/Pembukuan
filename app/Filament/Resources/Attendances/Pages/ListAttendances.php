<?php

namespace App\Filament\Resources\Attendances\Pages;

use App\Enums\AttendanceType;
use App\Filament\Concerns\OutletMonthScope;
use App\Filament\Resources\Attendances\AttendanceResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Daftar absensi per outlet & bulan (bar outlet + ‹ bulan ›) dengan ringkasan.
 */
class ListAttendances extends ListRecords
{
    use OutletMonthScope;

    protected static string $resource = AttendanceResource::class;

    protected string $dateColumn = 'work_date';

    protected function outletMonthStats(): array
    {
        $t = $this->scopedQuery()->toBase()
            ->selectRaw('SUM(CASE WHEN type = ? AND cancelled_at IS NULL THEN 1 ELSE 0 END) as check_ins', [AttendanceType::CheckIn->value])
            ->selectRaw('SUM(CASE WHEN late_minutes > 0 THEN 1 ELSE 0 END) as late')
            ->selectRaw('SUM(CASE WHEN early_minutes > 0 THEN 1 ELSE 0 END) as early')
            ->selectRaw('SUM(CASE WHEN is_flagged = 1 THEN 1 ELSE 0 END) as flagged')
            ->first();

        return [
            ['label' => 'Absen masuk', 'value' => (string) (int) $t->check_ins],
            ['label' => 'Terlambat', 'value' => (string) (int) $t->late, 'color' => $t->late ? 'warning' : 'success'],
            ['label' => 'Pulang awal', 'value' => (string) (int) $t->early, 'color' => $t->early ? 'warning' : 'success'],
            ['label' => 'Perlu ditinjau', 'value' => (string) (int) $t->flagged, 'color' => $t->flagged ? 'warning' : 'success'],
        ];
    }
}

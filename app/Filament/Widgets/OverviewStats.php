<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceType;
use App\Enums\PinRequestStatus;
use App\Enums\ShiftChangeStatus;
use App\Models\Attendance;
use App\Models\BookkeepingEntry;
use App\Models\Employee;
use App\Models\LoginLog;
use App\Models\OutletShift;
use App\Models\PinChangeRequest;
use App\Models\ScheduleSlot;
use App\Models\ShiftChangeRequest;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

/**
 * Ringkasan lintas modul di dashboard admin.
 */
class OverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $today = today()->toDateString();
        $recapShifts = OutletShift::query()->where('requires_recap', true)->whereHas('outlet', fn ($q) => $q->where('is_active', true))->count();
        $flagged = BookkeepingEntry::query()->where('is_flagged', true)->count();

        $entriesToday = BookkeepingEntry::query()->where('entry_date', $today);
        $filled = (clone $entriesToday)->count();
        $selisih = (int) (clone $entriesToday)->sum('selisih');

        $emptySlotsToday = ScheduleSlot::query()->where('date', $today)->whereNull('employee_id')->count();
        $scheduledToday = ScheduleSlot::query()->where('date', $today)->whereNotNull('employee_id')->count();
        $checkIns = Attendance::query()->notCancelled()->where('work_date', $today)->where('type', AttendanceType::CheckIn);
        $checkedIn = (clone $checkIns)->count();
        $late = (clone $checkIns)->whereNotNull('late_minutes')->count();
        $attendanceFlagged = Attendance::flagged()->count();
        $staff = Employee::active()->selectRaw('SUM(CASE WHEN is_fulltime = 1 THEN 1 ELSE 0 END) ft, COUNT(*) total')->first();
        $pendingPin = PinChangeRequest::where('status', PinRequestStatus::Pending)->count()
            + ShiftChangeRequest::where('status', ShiftChangeStatus::Pending)->count();

        $failed = LoginLog::query()->where('event', 'login_failed')->where('created_at', '>=', now()->subDay());
        $failedCount = (clone $failed)->count();
        $topTargets = (clone $failed)->selectRaw('username, COUNT(*) n')->groupBy('username')->orderByDesc('n')->limit(3)->get()
            ->map(fn ($r) => "{$r->username} ({$r->n})")->implode(', ');

        return [
            Stat::make('Pembukuan hari ini', "{$filled} / {$recapShifts} shift")
                ->description('Selisih total: '.Number::currency($selisih, 'IDR', 'id', 0).($flagged ? " · {$flagged} rekap perlu ditinjau" : ''))
                ->color($selisih === 0 ? 'success' : 'danger'),
            Stat::make('Absen masuk hari ini', "{$checkedIn} / {$scheduledToday} terjadwal")
                ->description(($late ? "{$late} terlambat" : 'Tidak ada yang terlambat').($attendanceFlagged ? " · {$attendanceFlagged} absen perlu ditinjau" : ''))
                ->color($late || $attendanceFlagged ? 'warning' : 'success'),
            Stat::make('Slot jadwal kosong hari ini', (string) $emptySlotsToday)
                ->color($emptySlotsToday ? 'warning' : 'success'),
            Stat::make('Karyawan aktif', (string) ($staff->total ?? 0))
                ->description(($staff->ft ?? 0).' fulltime · '.(($staff->total ?? 0) - ($staff->ft ?? 0)).' parttime'),
            Stat::make('Pengajuan menunggu (PIN & jadwal)', (string) $pendingPin)
                ->color($pendingPin ? 'warning' : 'gray'),
            Stat::make('Login gagal 24 jam', (string) $failedCount)
                ->description($topTargets ?: 'Aman')
                ->color($failedCount >= 20 ? 'danger' : ($failedCount ? 'warning' : 'success')),
        ];
    }
}

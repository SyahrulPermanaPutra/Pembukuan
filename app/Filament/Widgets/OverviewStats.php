<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceType;
use App\Enums\PinRequestStatus;
use App\Enums\ShiftChangeStatus;
use App\Enums\VisibilityMode;
use App\Filament\Pages\ScheduleOverview;
use App\Filament\Resources\ShiftChangeRequests\ShiftChangeRequestResource;
use App\Models\Attendance;
use App\Models\BookkeepingEntry;
use App\Models\LoginLog;
use App\Models\OutletShift;
use App\Models\PinChangeRequest;
use App\Models\RequestPeriod;
use App\Models\ScheduleSlot;
use App\Models\ScheduleVisibility;
use App\Models\ShiftChangeRequest;
use App\Support\IndonesianCalendar;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

/**
 * Ringkasan lintas modul di dashboard admin.
 */
class OverviewStats extends StatsOverviewWidget
{
    /** Bisa dibatasi admin per akun manajer (Akun Login -> Akses halaman). */
    public static function canView(): bool
    {
        return PanelAccess::canOpen(static::class);
    }

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $today = today()->toDateString();
        $lineId = PanelLine::id();
        $outletIds = PanelLine::outletIds();
        $recapShifts = OutletShift::query()->where('requires_recap', true)->whereHas('outlet', fn ($q) => $q->where('is_active', true)->forLine($lineId))->count();
        $flagged = BookkeepingEntry::query()->whereIn('outlet_id', $outletIds)->where('is_flagged', true)->count();

        $entriesToday = BookkeepingEntry::query()->whereIn('outlet_id', $outletIds)->where('entry_date', $today);
        $filled = (clone $entriesToday)->count();
        $selisih = (int) (clone $entriesToday)->sum('selisih');

        $emptySlotsToday = ScheduleSlot::query()->whereIn('outlet_id', $outletIds)->where('date', $today)->whereNull('employee_id')->count();
        $scheduledToday = ScheduleSlot::query()->whereIn('outlet_id', $outletIds)->where('date', $today)->whereNotNull('employee_id')->count();
        $checkIns = Attendance::query()->whereIn('outlet_id', $outletIds)->notCancelled()->where('work_date', $today)->where('type', AttendanceType::CheckIn);
        $checkedIn = (clone $checkIns)->count();
        $late = (clone $checkIns)->whereNotNull('late_minutes')->count();
        $attendanceFlagged = Attendance::flagged()->whereIn('outlet_id', $outletIds)->count();
        $pendingPin = PinChangeRequest::whereIn('employee_id', PanelLine::employeeIds())->where('status', PinRequestStatus::Pending)->count();
        $pendingChanges = ShiftChangeRequest::whereIn('employee_id', PanelLine::employeeIds())->where('status', ShiftChangeStatus::Pending)->count();
        [$nextLabel, $nextState, $nextColor] = $this->nextMonthSchedule();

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
            Stat::make('Pengajuan jadwal menunggu', (string) $pendingChanges)
                ->description($pendingPin ? "{$pendingPin} pengajuan ganti PIN juga menunggu" : 'Tidak ada pengajuan ganti PIN')
                ->color($pendingChanges || $pendingPin ? 'warning' : 'gray')
                ->url(ShiftChangeRequestResource::getUrl('index')),
            Stat::make("Jadwal {$nextLabel}", $nextState)
                ->color($nextColor)
                ->url(ScheduleOverview::getUrl()),
            Stat::make('Login gagal 24 jam', (string) $failedCount)
                ->description($topTargets ?: 'Aman')
                ->color($failedCount >= 20 ? 'danger' : ($failedCount ? 'warning' : 'success')),
        ];
    }

    /**
     * Status jadwal bulan depan: jendela request, sudah digenerate, sudah dipublikasikan ke karyawan.
     *
     * @return array{0: string, 1: string, 2: string} [label bulan, status, warna]
     */
    private function nextMonthSchedule(): array
    {
        $next = now()->addMonthNoOverflow();
        $label = IndonesianCalendar::MONTHS[$next->month].' '.$next->year;
        $start = IndonesianCalendar::monthStart($next->year, $next->month);
        $lineId = PanelLine::id();
        $generated = ScheduleSlot::query()->whereIn('outlet_id', PanelLine::outletIds())->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])->exists();
        $period = RequestPeriod::forMonth($next->year, $next->month, $lineId);

        return match (true) {
            ! $generated && $period === null => [$label, 'Jendela request belum dibuat', 'warning'],
            ! $generated && $period->isOpenAt(now()) => [$label, 'Request dibuka s/d '.$period->closes_at->translatedFormat('d M H:i'), 'info'],
            ! $generated => [$label, 'Belum digenerate', 'warning'],
            ScheduleVisibility::forMonth($next->year, $next->month, $lineId)->mode === VisibilityMode::Hidden => [$label, 'Draft, belum dipublikasikan', 'warning'],
            default => [$label, 'Sudah dipublikasikan', 'success'],
        };
    }
}

<?php

namespace App\Console\Commands;

use App\Enums\VisibilityMode;
use App\Models\AuditLog;
use App\Models\RequestPeriod;
use App\Models\ScheduleSlot;
use App\Models\ScheduleVisibility;
use App\Services\Jadwal\ScheduleGenerator;
use App\Support\IndonesianCalendar;
use Illuminate\Console\Command;
use Throwable;

/**
 * Generate jadwal otomatis begitu jendela request sebuah bulan ditutup.
 *
 * - Per lini bisnis (periode request milik satu lini).
 * - Hanya bulan yang jendelanya sudah tutup, belum lewat, dan lini itu belum punya jadwal sama sekali
 *   (jadwal yang sudah digenerate/diedit admin tidak pernah ditimpa).
 * - Hasilnya disembunyikan dari karyawan (visibilitas "Sembunyikan") sampai admin meninjau
 *   Catatan Generate dan mempublikasikannya di Lihat Jadwal.
 * Di hosting cPanel jalankan dari Cron Jobs tiap jam:
 *   php ~/ops/artisan jadwal:auto-generate
 */
class AutoGenerateSchedule extends Command
{
    protected $signature = 'jadwal:auto-generate';

    protected $description = 'Generate jadwal bulan yang jendela request-nya sudah ditutup (hasil disembunyikan sampai dipublikasikan admin)';

    public function handle(ScheduleGenerator $generator): int
    {
        $periods = RequestPeriod::query()->with('businessLine')->where('closes_at', '<=', now())->orderBy('year')->orderBy('month')->get();
        $done = 0;

        foreach ($periods as $period) {
            $start = IndonesianCalendar::monthStart($period->year, $period->month);
            $line = $period->businessLine;
            $label = sprintf('%04d-%02d', $period->year, $period->month).($line->isDefault() ? '' : " {$line->code}");
            if (! $line->is_active || $start->endOfMonth()->lt(today())
                || ScheduleSlot::query()->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
                    ->whereHas('outlet', fn ($q) => $q->where('business_line_id', $line->id))->exists()) {
                continue;
            }

            try {
                $result = $generator->generateMonth($period->year, $period->month, $line);
            } catch (Throwable $e) {
                report($e);
                $this->error("{$label}: gagal generate ({$e->getMessage()}).");

                continue;
            }

            ScheduleVisibility::put($period->year, $period->month, $line, ['mode' => VisibilityMode::Hidden, 'date_from' => null, 'date_to' => null]);
            AuditLog::record('schedule_auto_generated', $label, "{$result['slots']} slot, {$result['notes']} catatan; disembunyikan sampai dipublikasikan");
            $this->info("{$label}: {$result['slots']} slot, {$result['notes']} catatan. Disembunyikan sampai admin mempublikasikan.");
            $done++;
        }

        if ($done === 0) {
            $this->line('Tidak ada bulan yang perlu digenerate.');
        }

        return self::SUCCESS;
    }
}

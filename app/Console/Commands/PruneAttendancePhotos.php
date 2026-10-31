<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Hapus foto absen yang lebih lama dari ABSENSI_PHOTO_RETENTION_DAYS (data absennya tetap ada).
 * Di hosting cPanel jalankan langsung dari Cron Jobs, sekali sehari:
 *   php ~/kasir-aman/artisan absensi:prune-photos
 */
class PruneAttendancePhotos extends Command
{
    protected $signature = 'absensi:prune-photos {--days= : Simpan foto sekian hari terakhir (default dari config)}';

    protected $description = 'Hapus foto bukti absen yang sudah melewati masa simpan';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('absensi.photo_retention_days'));
        if ($days < 1) {
            $this->error('Masa simpan minimal 1 hari.');

            return self::FAILURE;
        }

        $disk = Storage::disk(config('absensi.photo_disk'));
        $count = 0;
        Attendance::query()->whereNotNull('photo_path')->where('recorded_at', '<', now()->subDays($days))
            ->chunkById(200, function ($rows) use ($disk, &$count) {
                foreach ($rows as $a) {
                    $disk->delete($a->photo_path);
                    $a->forceFill(['photo_path' => null])->saveQuietly();
                    $count++;
                }
            });

        $this->info("{$count} foto absen lebih dari {$days} hari dihapus.");

        return self::SUCCESS;
    }
}

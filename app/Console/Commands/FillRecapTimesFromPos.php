<?php

namespace App\Console\Commands;

use App\Exceptions\PosUnavailableException;
use App\Models\AuditLog;
use App\Models\BookkeepingEntry;
use App\Models\PayrollPayment;
use App\Services\Kasir\PosSales;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Isi jam mulai/selesai rekap dari jam kasir membuka & menutup shift POS XenPOS.
 *
 * Hanya rekap yang jamnya kosong, atau yang ditandai karena masalah jam (hasil import spreadsheet).
 * Bila jam satu-satunya alasan tanda "perlu ditinjau", tandanya dihapus; alasan lain tetap.
 * Rekap pada tanggal yang gajinya sudah dibayar dilewati.
 */
class FillRecapTimesFromPos extends Command
{
    protected $signature = 'kasir:jam-dari-pos
        {--from= : Tanggal awal (Y-m-d)}
        {--to= : Tanggal akhir (Y-m-d)}
        {--dry-run : Simulasi saja, tidak ada yang disimpan}';

    protected $description = 'Isi jam rekap yang kosong/salah dari jam buka-tutup shift POS';

    /** Masalah jam yang ditulis kasir:import-csv. */
    private const TIME_PROBLEM = "/^(jam kosong|jam '.*' tidak terbaca|hanya ada satu jam .*|jam mulai .* setelah jam selesai .*)$/";

    private const IMPORT_PREFIX = 'Import spreadsheet: ';

    public function handle(PosSales $pos): int
    {
        if (! $this->option('from') || ! $this->option('to')) {
            $this->error('Isi --from dan --to, mis. --from=2026-10-29 --to=2026-11-28.');

            return self::FAILURE;
        }
        $dryRun = (bool) $this->option('dry-run');

        $entries = BookkeepingEntry::query()->with(['outlet', 'outletShift'])
            ->whereBetween('entry_date', [$this->option('from'), $this->option('to')])
            ->where(fn (Builder $q) => $q->whereNull('start_time')->orWhereNull('end_time')
                ->orWhere(fn (Builder $q) => $q->where('is_flagged', true)->where('flag_reason', 'like', '%jam%')))
            ->orderBy('entry_date')->orderBy('outlet_id')->get();

        $report = [];
        $stats = ['diisi' => 0, 'gagal' => 0];
        $posDays = [];
        foreach ($entries as $entry) {
            $remaining = $this->remainingProblems($entry);
            $hadTimeProblem = $remaining !== null
                && count($remaining) < count(explode('; ', substr((string) $entry->flag_reason, strlen(self::IMPORT_PREFIX))));
            if ($entry->start_time !== null && $entry->end_time !== null && ! $hadTimeProblem) {
                continue; // jam sudah ada dan tanda bukan karena jam
            }

            $label = [$entry->entry_date->toDateString(), $entry->outlet->name, $entry->outletShift->label];
            if (PayrollPayment::covers($entry->entry_date)) {
                $report[] = [...$label, '-', 'dilewati', 'gaji tanggal ini sudah dibayar'];
                $stats['gagal']++;

                continue;
            }

            $key = $entry->outlet_id.'|'.$entry->entry_date->toDateString();
            try {
                $posDays[$key] ??= $pos->shiftsOn($entry->outlet, $entry->entry_date->toDateString());
            } catch (PosUnavailableException $e) {
                $posDays[$key] = $e->getMessage();
            }
            $shift = is_array($posDays[$key]) ? ($posDays[$key][$entry->outlet_shift_id] ?? null) : null;
            if ($shift === null || $shift['end'] === null) {
                $why = is_string($posDays[$key]) ? $posDays[$key] : ($shift === null ? 'shift POS tidak ditemukan' : 'shift POS belum ditutup');
                $report[] = [...$label, '-', 'gagal', $why];
                $stats['gagal']++;

                continue;
            }

            $times = $shift['start']->format('H:i').'–'.$shift['end']->format('H:i');
            $changes = ['start_time' => $shift['start']->format('H:i'), 'end_time' => $shift['end']->format('H:i')];
            if ($entry->is_flagged && $remaining !== null) {
                $changes += $remaining === []
                    ? ['is_flagged' => false, 'flag_reason' => null]
                    : ['flag_reason' => self::IMPORT_PREFIX.implode('; ', $remaining)];
            }
            if (! $dryRun) {
                $entry->update($changes);
            }
            $stats['diisi']++;
            $report[] = [...$label, $times, 'diisi', match (true) {
                ! $entry->is_flagged || $remaining === null => '',
                $remaining === [] => 'tanda tinjau dihapus',
                default => 'tetap ditandai: '.implode('; ', $remaining),
            }];
        }

        if (! $dryRun && $stats['diisi'] > 0) {
            AuditLog::record('bookkeeping_times_from_pos', "{$this->option('from')}..{$this->option('to')}", "{$stats['diisi']} rekap");
        }

        $this->table(['Tanggal', 'Outlet', 'Shift', 'Jam POS', 'Status', 'Catatan'], $report);
        $this->info(sprintf('%s%d rekap diisi jamnya, %d tidak bisa.', $dryRun ? '[SIMULASI, tidak disimpan] ' : '', $stats['diisi'], $stats['gagal']));

        return self::SUCCESS;
    }

    /**
     * Alasan tanda import yang tersisa setelah masalah jam dibuang; null = tanda bukan dari import (biarkan).
     *
     * @return list<string>|null
     */
    private function remainingProblems(BookkeepingEntry $entry): ?array
    {
        $reason = (string) $entry->flag_reason;
        if (! str_starts_with($reason, self::IMPORT_PREFIX)) {
            return null;
        }

        return array_values(array_filter(
            explode('; ', substr($reason, strlen(self::IMPORT_PREFIX))),
            fn (string $p) => ! preg_match(self::TIME_PROBLEM, $p),
        ));
    }
}

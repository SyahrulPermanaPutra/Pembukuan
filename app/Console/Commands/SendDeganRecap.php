<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\Kasir\XenPosClient;
use App\Services\Stok\AutoUsage;
use App\Services\Stok\DeganDailyRecap;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Kirim rekap sisa degan per outlet ke WhatsApp owner, tiap malam jam 00.00 (rekap hari kerja kemarin).
 * Sebelum dihitung, penjualan POS hari itu disinkron dulu supaya Degan Ijo sudah dikurangi penjualannya.
 * Di hosting cPanel jalankan langsung dari Cron Jobs (zona waktu server harus WIB):
 *   0 0 * * * php ~/ops/artisan stok:rekap-degan
 * Coba tanpa kirim: php artisan stok:rekap-degan --dry-run
 */
class SendDeganRecap extends Command
{
    protected $signature = 'stok:rekap-degan
        {--date= : Tanggal rekap (Y-m-d), default kemarin}
        {--dry-run : Tampilkan pesan saja, tidak dikirim}';

    protected $description = 'Kirim rekap sisa degan harian per outlet ke WhatsApp owner';

    public function handle(DeganDailyRecap $recap, WhatsAppClient $whatsApp): int
    {
        $date = CarbonImmutable::parse($this->option('date') ?? 'yesterday')->startOfDay();

        if (! $this->option('dry-run') && XenPosClient::isConfigured() && AutoUsage::enabled()) {
            $this->call('stok:sync-pos-sales', ['--from' => $date->toDateString(), '--to' => $date->toDateString()]);
        }

        $rows = $recap->rows();
        $this->line($recap->text($rows, $date));
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $recipients = config('stok.rekap_degan.to');
        if (! WhatsAppClient::isConfigured() || $recipients === []) {
            $this->error('WhatsApp belum diatur (WHATSAPP_TOKEN, WHATSAPP_PHONE_NUMBER_ID, WHATSAPP_REKAP_DEGAN_TO).');

            return self::FAILURE;
        }

        $params = $recap->templateParams($rows, $date);
        $failed = false;
        foreach ($recipients as $to) {
            try {
                $whatsApp->sendTemplate($to, config('stok.rekap_degan.template'), $params);
                $this->info("Terkirim ke {$to}.");
            } catch (RuntimeException $e) {
                $failed = true;
                report($e);
                $this->error("{$to}: {$e->getMessage()}");
            }
        }
        AuditLog::record('degan_recap_sent', null, $date->toDateString().($failed ? ' · ada yang gagal' : ''));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

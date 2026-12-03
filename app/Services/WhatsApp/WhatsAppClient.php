<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Kirim pesan template lewat WhatsApp Cloud API resmi (Meta):
 * POST graph.facebook.com/{versi}/{phone_number_id}/messages dengan token akses permanen.
 * Pengirim = nomor yang didaftarkan di Meta; isi variabel template tidak boleh berisi baris baru.
 */
class WhatsAppClient
{
    public static function isConfigured(): bool
    {
        return filled(config('services.whatsapp.token')) && filled(config('services.whatsapp.phone_number_id'));
    }

    /**
     * Nomor Indonesia ke format internasional tanpa "+": 0896… / +62896… → 62896….
     */
    public static function normalizeNumber(string $number): string
    {
        $digits = preg_replace('/\D/', '', $number);

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }

    /**
     * @param  list<string>  $params  isi {{1}}, {{2}}, … sesuai urutan di template
     *
     * @throws RuntimeException bila Meta menolak (pesan error dari Meta ikut)
     */
    public function sendTemplate(string $to, string $template, array $params): void
    {
        $config = config('services.whatsapp');
        $response = Http::withToken($config['token'])->timeout($config['timeout'])
            ->post("https://graph.facebook.com/{$config['api_version']}/{$config['phone_number_id']}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => self::normalizeNumber($to),
                'type' => 'template',
                'template' => [
                    'name' => $template,
                    'language' => ['code' => $config['template_lang']],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(fn (string $text) => ['type' => 'text', 'text' => $text], $params),
                    ]],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp gagal ('.$response->status().'): '.($response->json('error.message') ?? $response->body()));
        }
    }
}

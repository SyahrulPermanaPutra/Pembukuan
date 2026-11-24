<?php

namespace App\Services\Stok;

use App\Exceptions\PosUnavailableException;
use App\Models\Outlet;
use App\Services\Kasir\XenPosClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menyalin penjualan per menu dari POS XenPOS ke `pos_item_sales` + `pos_modifier_sales`
 * (ringkasan per outlet + tanggal kerja), sebagai dasar pemakaian menurut resep dan prediksi belanja.
 *
 * - Tanggal kerja = tanggal lokal saat shift POS dibuka (shift lewat tengah malam tetap masuk hari mulainya);
 *   karena itu transaksi diambil sampai H+1 lalu disaring.
 * - Qty = qty terjual − qty refund per baris item. Modifier dihitung sebanyak qty bersih baris itemnya.
 * - Rentang yang disinkron diganti utuh (hapus lalu isi), jadi aman dijalankan ulang.
 */
class PosItemSalesSync
{
    public function __construct(private XenPosClient $client) {}

    /**
     * @return array{items: int, modifiers: int} jumlah baris ringkasan yang tersimpan
     *
     * @throws PosUnavailableException
     */
    public function sync(Outlet $outlet, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($outlet->pos_outlet_id === null) {
            throw new PosUnavailableException("Outlet {$outlet->name} belum dipetakan ke POS.");
        }

        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();
        $transactions = $this->client->transactions($outlet->pos_outlet_id, $fromDate, $to->addDay()->toDateString());

        $items = [];
        $modifiers = [];
        foreach ($transactions as $transaction) {
            $date = $this->workDate($transaction);
            if ($date === null || $date < $fromDate || $date > $toDate) {
                continue;
            }

            foreach ($transaction['items'] ?? [] as $line) {
                $refunded = array_sum(array_map(fn (array $r) => (float) ($r['quantity'] ?? 0), $line['refunds'] ?? []));
                $quantity = (float) ($line['quantity'] ?? 0) - $refunded;
                if ($quantity <= 0 || empty($line['item_id'])) {
                    continue;
                }

                $variantId = (string) ($line['variant_id'] ?? '');
                $key = "{$date}|{$line['item_id']}|{$variantId}";
                $items[$key] ??= [
                    'outlet_id' => $outlet->id, 'sales_date' => $date,
                    'pos_item_id' => $line['item_id'], 'pos_variant_id' => $variantId,
                    'item_name' => $line['item_name'] ?? '-', 'variant_name' => $line['variant_name'] ?? null,
                    'category_name' => $line['category_name'] ?? null, 'quantity' => 0,
                ];
                $items[$key]['quantity'] += $quantity;

                foreach ($line['modifiers'] ?? [] as $modifier) {
                    if (empty($modifier['modifier_item_id'])) {
                        continue;
                    }
                    $modKey = "{$key}|{$modifier['modifier_item_id']}";
                    $modifiers[$modKey] ??= [
                        'outlet_id' => $outlet->id, 'sales_date' => $date,
                        'pos_item_id' => $line['item_id'], 'pos_variant_id' => $variantId,
                        'pos_modifier_id' => $modifier['modifier_item_id'],
                        'modifier_name' => $modifier['modifier_name'] ?? '-', 'quantity' => 0,
                    ];
                    $modifiers[$modKey]['quantity'] += $quantity;
                }
            }
        }

        DB::transaction(function () use ($outlet, $fromDate, $toDate, $items, $modifiers) {
            foreach (['pos_item_sales', 'pos_modifier_sales'] as $table) {
                DB::table($table)->where('outlet_id', $outlet->id)->whereBetween('sales_date', [$fromDate, $toDate])->delete();
            }
            foreach (array_chunk(array_values($items), 500) as $chunk) {
                DB::table('pos_item_sales')->insert($chunk);
            }
            foreach (array_chunk(array_values($modifiers), 500) as $chunk) {
                DB::table('pos_modifier_sales')->insert($chunk);
            }
        });

        return ['items' => count($items), 'modifiers' => count($modifiers)];
    }

    /**
     * @param  array<string, mixed>  $transaction
     */
    private function workDate(array $transaction): ?string
    {
        $time = $transaction['shift']['starting_date'] ?? $transaction['createdAt'] ?? null;

        return $time ? CarbonImmutable::parse($time)->setTimezone(config('app.timezone'))->toDateString() : null;
    }
}

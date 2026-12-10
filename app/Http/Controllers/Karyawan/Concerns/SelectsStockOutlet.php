<?php

namespace App\Http\Controllers\Karyawan\Concerns;

use App\Models\Outlet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Outlet yang sedang dikelola stoknya di portal, hanya dari outlet yang menjadi tanggung jawab
 * karyawan: ?outlet= → pilihan terakhir (session) → outlet tugas hari ini → yang pertama.
 */
trait SelectsStockOutlet
{
    protected function stockOutlet(Request $request): Outlet
    {
        $outlets = $this->stockOutlets($request);
        abort_if($outlets->isEmpty(), 403, 'Kamu belum ditunjuk sebagai penanggung jawab stok outlet mana pun.');

        $candidates = [
            $request->integer('outlet') ?: null,
            $request->session()->get('stock_outlet_id'),
            $request->user('employee')->currentOutletId(),
        ];
        $outlet = collect($candidates)->filter()->map(fn ($id) => $outlets->firstWhere('id', (int) $id))->filter()->first()
            ?? $outlets->first();

        $request->session()->put('stock_outlet_id', $outlet->id);

        return $outlet;
    }

    /**
     * @return Collection<int, Outlet>
     */
    protected function stockOutlets(Request $request): Collection
    {
        return $request->user('employee')->stockOutlets()->where('is_active', true)
            ->orderBy('sort_order')->orderBy('outlets.id')->get(['outlets.id', 'outlets.business_line_id', 'outlets.name', 'outlets.code', 'outlets.pos_outlet_id']);
    }
}

{{-- Kolom Sisa terakhir + Perkiraan satu barang (butuh $balances, $lastCount, $item). --}}
<td class="num">{{ $lastCount ? \App\Services\Stok\Quantity::format($balances[$item->id]['last']) : '—' }}</td>
<td class="num">{{ \App\Services\Stok\Quantity::format($balances[$item->id]['estimate']) }}</td>

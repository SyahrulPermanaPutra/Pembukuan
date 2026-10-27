@php
  $q = fn ($n) => \App\Services\Stok\Quantity::format($n);
  $cell = 'padding:.45rem .5rem; border-bottom:1px solid rgba(127,127,127,.15)';
@endphp
<div>
  <p style="font-size:.875rem; opacity:.75; margin-bottom:.75rem">
    Dihitung oleh {{ $count->counterLabel() }} pukul {{ $count->created_at->format('H:i') }}.
    <strong>Selisih = fisik − catatan.</strong> Minus berarti barang di outlet lebih sedikit dari yang tercatat
    (pemakaian tidak dicatat, rusak, atau hilang). Pemakaian = total pemakaian tercatat sejak opname sebelumnya.
    @if ($count->note) <br>Catatan: {{ $count->note }} @endif
  </p>
  <div style="overflow-x:auto">
    <table style="width:100%; border-collapse:collapse; font-size:.875rem">
      <thead>
        <tr style="text-align:left; border-bottom:1px solid rgba(127,127,127,.3)">
          <th style="padding:.45rem .5rem">Barang</th>
          <th style="padding:.45rem .5rem; text-align:right">Pemakaian tercatat</th>
          <th style="padding:.45rem .5rem; text-align:right">Stok catatan</th>
          <th style="padding:.45rem .5rem; text-align:right">Stok fisik</th>
          <th style="padding:.45rem .5rem; text-align:right">Selisih</th>
          <th style="padding:.45rem .5rem; text-align:right">% dari pemakaian</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($count->items->sortBy('difference') as $line)
          @php($color = $line->difference < 0 ? '#dc2626' : ($line->difference > 0 ? '#d97706' : 'inherit'))
          <tr>
            <td style="{{ $cell }}; font-weight:600">{{ $line->item->name }} <span style="opacity:.6; font-weight:400">({{ $line->item->unit }})</span></td>
            <td style="{{ $cell }}; text-align:right">{{ $q($line->usage_quantity) }}</td>
            <td style="{{ $cell }}; text-align:right">{{ $q($line->system_quantity) }}</td>
            <td style="{{ $cell }}; text-align:right">{{ $q($line->physical_quantity) }}</td>
            <td style="{{ $cell }}; text-align:right; font-weight:700; color:{{ $color }}">{{ \App\Services\Stok\Quantity::signed($line->difference) }}</td>
            <td style="{{ $cell }}; text-align:right; color:{{ $color }}">
              {{ $line->usage_quantity > 0 && $line->difference != 0 ? \App\Services\Stok\Quantity::signed(round($line->difference / $line->usage_quantity * 100, 1)).'%' : '—' }}
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  @php($trace = $count->trace())
  <h3 style="font-weight:600; margin:1.25rem 0 .5rem">
    Penelusuran {{ $trace['from'] ? 'sejak opname '.\Illuminate\Support\Carbon::parse($trace['from'])->translatedFormat('d M') : 'sejak awal pencatatan' }}
  </h3>
  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:1rem; font-size:.875rem">
    <div>
      <p style="font-weight:600; margin-bottom:.25rem">Petugas bertugas (rekap pembukuan)</p>
      @forelse ($trace['on_duty'] as $p)
        <div style="{{ $cell }}">{{ $p['code'] }} · {{ $p['name'] }} <span style="opacity:.6">— {{ $p['shifts'] }} shift</span></div>
      @empty
        <p style="opacity:.6">Tidak ada rekap pembukuan di periode ini.</p>
      @endforelse
    </div>
    <div>
      <p style="font-weight:600; margin-bottom:.25rem">Pemakaian dicatat per shift</p>
      @forelse ($trace['usage'] as $u)
        <div style="{{ $cell }}"><strong>{{ $u['date'] }} · {{ $u['shift'] }}</strong> ({{ $u['by'] }})<br><span style="opacity:.75">{{ $u['lines'] }}</span></div>
      @empty
        <p style="opacity:.6">Tidak ada pemakaian yang dicatat — selisih minus kemungkinan karena pemakaian tidak diinput.</p>
      @endforelse
    </div>
  </div>
</div>

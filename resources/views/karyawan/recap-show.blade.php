@extends('layouts.karyawan')

@section('title', 'Rincian Rekap')
@section('container-class', 'narrow')

@section('content')
@php($rp = fn (int $n) => ($n < 0 ? '-Rp' : 'Rp').number_format(abs($n), 0, ',', '.'))
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
<p class="small" style="margin:0 0 6px"><a href="{{ route('karyawan.recap.history') }}">← Riwayat Shift</a></p>
<h1 style="margin-bottom:4px">{{ $entry->entry_date->translatedFormat('l, d M Y') }}</h1>
<p class="small muted" style="margin-top:0">
  {{ $entry->outlet->name }} · {{ $entry->outletShift->label }} · jam kerja {{ substr($entry->start_time, 0, 5) }}–{{ substr($entry->end_time, 0, 5) }}<br>
  Dikirim {{ $entry->submitter?->code ?? 'admin' }} · {{ $entry->created_at->format('d/m H:i') }}
  @if ($entry->is_flagged) <span class="badge badge-warn">Ditinjau admin</span> @else <span class="badge">Tercatat</span> @endif
</p>

<div class="card">
  <h3>Pembukuan</h3>
  <table class="data-table">
    <tr><td>Total transaksi</td><td class="num"><strong>{{ $rp((int) $entry->transaksi) }}</strong></td></tr>
    @foreach ($receiptFields as $field => $label)
      <tr><td>{{ $label }}</td><td class="num">{{ $rp((int) $entry->{$field}) }}</td></tr>
    @endforeach
    <tr><td><strong>Selisih</strong></td><td class="num"><strong>{{ $rp((int) $entry->selisih) }}</strong></td></tr>
  </table>
</div>

<div class="card">
  <h3>Petugas shift</h3>
  <p style="margin:0">{{ $entry->participants->map(fn ($p) => $p->employee->code.' · '.$p->employee->name)->implode(', ') }}</p>
</div>

@if ($entry->stock_summary)
  <div class="card">
    <h3>Stok shift ini</h3>
    @php($hasWaste = collect($entry->stock_summary)->contains(fn ($r) => ! empty($r['susut'])))
    <p class="small muted" style="margin-top:0">Awal − terpakai{{ $hasWaste ? ' − minus (rusak/susut)' : '' }} shift ini = sisa stok sistem saat rekap dikirim. Cocokkan dengan fisik (Cup: sisa slop di meja).</p>
    <table class="data-table">
      <thead><tr><th>Barang</th><th class="num">Awal</th><th class="num">Terpakai</th>@if ($hasWaste)<th class="num">Minus</th>@endif<th class="num">Sisa</th><th class="num">Fisik</th></tr></thead>
      @foreach ($entry->stock_summary as $name => $row)
        @php($beda = $row['fisik'] !== null && ! \App\Services\Kasir\RecapSubmission::physicalMatches($row['fisik'], $row['sisa'], $row['pack'] ?? null))
        <tr>
          <td>{{ $name }}</td>
          <td class="num">{{ $q($row['sisa'] + $row['terpakai'] + ($row['susut'] ?? 0)) }}</td>
          <td class="num">{{ $row['terpakai'] ? '−'.$q($row['terpakai']).' '.$row['unit'] : '–' }}</td>
          @if ($hasWaste)<td class="num">{{ empty($row['susut']) ? '–' : '−'.$q($row['susut']) }}</td>@endif
          <td class="num">{{ $q($row['sisa']) }}</td>
          <td class="num">@if ($row['fisik'] === null) – @else {{ $q($row['fisik']) }}@if (isset($row['pack'])) <span class="small muted">meja</span>@endif @if ($beda) <span class="badge badge-warn">beda</span>@endif @endif</td>
        </tr>
      @endforeach
    </table>
  </div>
@elseif ($usage->isNotEmpty() || $counts->isNotEmpty() || $entry->physical_info)
  <div class="card">
    <h3>Stok shift ini</h3>
    <table class="data-table">
      @foreach ($usage as $m)
        <tr><td>Pemakaian {{ $m->item->name }}</td><td class="num">{{ $q(abs($m->quantity)) }} {{ $m->item->unit }}</td></tr>
      @endforeach
      @foreach ($counts as $m)
        <tr><td>Hitung fisik {{ $m->item->name }}</td><td class="num">{{ \Illuminate\Support\Str::after($m->note, '· ') }} {{ $m->item->unit }}</td></tr>
      @endforeach
      @foreach ($entry->physical_info ?? [] as $name => $qty)
        <tr><td>Fisik {{ $name }} (info)</td><td class="num">{{ $q($qty) }}</td></tr>
      @endforeach
    </table>
  </div>
@endif
@endsection

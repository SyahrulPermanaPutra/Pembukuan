@extends('layouts.karyawan')

@section('title', 'Riwayat stok')
@section('container-class', 'narrow')

@section('content')
@include('karyawan.stock.partials.nav', ['title' => 'Riwayat stok · '.$outlet->shortName()])

<div class="card">
  <form method="get">
    <label for="type" style="margin-top:0">Jenis</label>
    <select id="type" name="type" onchange="this.form.submit()">
      <option value="">Semua</option>
      @foreach (\App\Enums\StockMovementType::cases() as $case)
        <option value="{{ $case->value }}" @selected($case === $type)>{{ $case->label() }}</option>
      @endforeach
    </select>
    <noscript><button class="btn btn-sm" type="submit">Tampilkan</button></noscript>
  </form>

  @if ($movements->isEmpty())
    <p class="muted">Belum ada riwayat stok.</p>
  @else
    <table class="data-table" style="margin-top:12px">
      <thead><tr><th>Waktu</th><th>Barang</th><th class="num">Jumlah</th><th>Oleh</th></tr></thead>
      <tbody>
        @foreach ($movements as $m)
          <tr>
            <td>{{ $m->created_at->translatedFormat('d M') }}<br><span class="small muted">{{ $m->created_at->format('H:i') }}</span></td>
            <td>{{ $m->item->name }}<br><span class="small muted">{{ $m->type->label() }}{{ $m->outletShift ? ' · '.$m->outletShift->label : '' }}{{ $m->note ? ' · '.$m->note : '' }}</span></td>
            <td class="num">{{ \App\Services\Stok\Quantity::signed($m->quantity) }} {{ $m->item->unit }}</td>
            <td>{{ $m->actorLabel() }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</div>

@if ($movements->hasPages())
  <nav class="pager" aria-label="Halaman riwayat">
    @if ($movements->previousPageUrl())<a class="btn btn-outline btn-sm" href="{{ $movements->previousPageUrl() }}">← Lebih baru</a>@else<span></span>@endif
    @if ($movements->nextPageUrl())<a class="btn btn-outline btn-sm" href="{{ $movements->nextPageUrl() }}">Lebih lama →</a>@endif
  </nav>
@endif
@endsection

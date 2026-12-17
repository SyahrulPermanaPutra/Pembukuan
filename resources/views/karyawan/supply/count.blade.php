@extends('layouts.karyawan')

@section('title', 'Hitung Sisa')
@section('container-class', 'narrow')

@section('content')
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
<h1>Hitung Sisa</h1>
@error('closing') <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror

@if ($count)
  <div class="card">
    <p class="muted small" style="margin-top:0">
      Sisa stasiun <strong>{{ $employee->station->name }}</strong> {{ $date->translatedFormat('l, d M') }} sudah dihitung oleh
      <strong>{{ $count->employee->name }}</strong> pukul {{ $count->created_at->format('H:i') }}.
      Pemakaian = sisa awal + diterima − spoiled − wasted − sisa.
    </p>
    <table class="data-table">
      <thead><tr><th>Barang</th><th class="num">Awal</th><th class="num">Terima</th><th class="num">Rusak/Buang</th><th class="num">Sisa</th><th class="num">Pakai</th></tr></thead>
      <tbody>
        @foreach ($count->items as $row)
          <tr>
            <td>{{ $row->item->name }} <span class="muted small">{{ $row->item->unit }}</span></td>
            <td class="num">{{ $q($row->opening) }}</td>
            <td class="num">{{ $q($row->received) }}</td>
            <td class="num">{{ $q($row->spoiled + $row->wasted) }}</td>
            <td class="num">{{ $q($row->closing) }}</td>
            <td class="num" @if ($row->usage < 0) style="color:var(--danger); font-weight:600" @endif><strong>{{ $q($row->usage) }}</strong></td>
          </tr>
        @endforeach
      </tbody>
    </table>
    @if ($count->items->contains(fn ($r) => $r->usage < 0))
      <p class="small" style="color:var(--danger)">Pakai minus = sisa fisik lebih banyak dari yang tercatat (mis. permintaan belum diserahkan lewat aplikasi).</p>
    @endif
  </div>
@elseif ($items->isEmpty())
  <div class="card"><p class="muted">Belum ada barang yang perlu dihitung di stasiun {{ $employee->station->name }}: belum ada barang yang diterima dari gudang sejak hitungan terakhir.</p></div>
@else
  <div class="card">
    <p class="muted small" style="margin-top:0">
      Stasiun <strong>{{ $employee->station->name }}</strong> · {{ $date->translatedFormat('l, d M') }}.
      Hitung barang yang <strong>masih ada</strong> di stasiun saat tutup, lalu isi semua (0 jika habis). Cukup satu orang per stasiun per hari.
      Daftar = barang yang diterima dari gudang sejak hitungan terakhir atau masih bersisa.
    </p>
    @include('karyawan.supply.partials.last-count')
    <form method="post" action="{{ route('karyawan.supply.count.store') }}" onsubmit="return confirm('Kirim hitung sisa? Tidak bisa diubah setelah dikirim.')">
      @csrf
      <table class="data-table">
        <thead><tr><th>Barang</th><th class="num">Sisa terakhir</th><th class="num">Perkiraan</th><th class="num">Sisa fisik</th></tr></thead>
        <tbody>
          @foreach ($items as $item)
            <tr>
              <td><label for="closing-{{ $item->id }}" style="margin:0; font-weight:400">{{ $item->name }} <span class="muted small">({{ $item->unit }})</span></label></td>
              @include('karyawan.supply.partials.balance-cells')
              <td class="num">
                <input class="qty" id="closing-{{ $item->id }}" type="number" name="closing[{{ $item->id }}]" value="{{ old("closing.{$item->id}") }}"
                  min="0" step="{{ $whole ? 1 : '0.01' }}" inputmode="{{ $whole ? 'numeric' : 'decimal' }}" required aria-label="Sisa {{ $item->name }} ({{ $item->unit }})">
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <button class="btn btn-block" type="submit">Kirim hitung sisa</button>
    </form>
  </div>
@endif
@endsection

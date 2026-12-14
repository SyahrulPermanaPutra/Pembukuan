@extends('layouts.karyawan')

@section('title', 'Stok Opname')
@section('container-class', 'narrow')

@section('content')
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
@include('karyawan.stock.partials.nav', ['title' => 'Opname · '.$outlet->shortName()])

@if ($todayCount)
  <div class="card">
    <h3>Hasil opname hari ini</h3>
    <p class="small muted" style="margin-top:0">Dihitung oleh {{ $todayCount->counterLabel() }} pukul {{ $todayCount->created_at->format('H:i') }}. Selisih = fisik − catatan.</p>
    <table class="data-table">
      <thead><tr><th>Barang</th><th class="num">Catatan</th><th class="num">Fisik</th><th class="num">Selisih</th></tr></thead>
      <tbody>
        @foreach ($todayCount->items as $line)
          <tr>
            <td>{{ $line->item->name }}</td>
            <td class="num">{{ $q($line->system_quantity) }}</td>
            <td class="num">{{ $q($line->physical_quantity) }}</td>
            <td @class(['num', 'diff-minus' => $line->difference < 0, 'diff-plus' => $line->difference > 0])>{{ \App\Services\Stok\Quantity::signed($line->difference) }} {{ $line->item->unit }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@elseif (! $isCountDay)
  <div class="card center muted">Stok opname dilakukan setiap hari {{ $countDayName }} (bisa disusulkan sampai {{ config('stok.count_grace_days') }} hari sesudahnya bila terlewat).</div>
@elseif ($items->isEmpty())
  <div class="card center muted">Belum ada barang stok. Hubungi admin.</div>
@else
  <div class="card">
    <h3>Hitung fisik semua barang</h3>
    @if ($isCatchUp)
      <div class="flash flash-info">Opname susulan untuk {{ $countDayName }}, {{ $lastCountDay->translatedFormat('d M') }}.</div>
    @endif
    <p class="muted small" style="margin-top:0">Hitung langsung barang yang ada di outlet, lalu isi jumlahnya (isi 0 bila habis). Jumlah catatan sengaja tidak ditampilkan agar hitungan benar-benar dari fisik; selisihnya muncul setelah disimpan.</p>
    @if ($dailyCounted->isNotEmpty())
      <p class="muted small">Tidak perlu dihitung di sini: {{ $dailyCounted->implode(', ') }} (lewat hitung fisik di Rekap Pembukuan).</p>
    @endif
    <form method="post" action="{{ route('karyawan.stock.count.store') }}" onsubmit="return confirm('Simpan hasil opname? Stok outlet akan disetel ke jumlah fisik ini.')">
      @csrf
      <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
      <table class="data-table">
        <thead><tr><th>Barang</th><th class="num">Jumlah fisik</th></tr></thead>
        <tbody>
          @foreach ($items as $item)
            <tr>
              <td><label for="item-{{ $item->id }}" style="margin:0; font-weight:400">{{ $item->name }} <span class="small muted">({{ $item->unit }})</span></label></td>
              <td class="num">
                <input class="qty" id="item-{{ $item->id }}" type="number" name="items[{{ $item->id }}]" value="{{ old("items.{$item->id}") }}"
                  min="0" step="0.01" inputmode="decimal" required aria-label="Jumlah fisik {{ $item->name }} ({{ $item->unit }})">
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <label for="note">Catatan (opsional)</label>
      <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255">
      <button class="btn btn-block" type="submit">Simpan opname</button>
    </form>
  </div>
@endif
@endsection

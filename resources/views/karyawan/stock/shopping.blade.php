@extends('layouts.karyawan')

@section('title', 'Belanja Senin')
@section('container-class', 'narrow')

@section('content')
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
@php($needed = collect($list['rows'])->where('need', '>', 0))
@include('karyawan.stock.partials.nav', ['title' => 'Belanja Senin · '.$outlet->shortName()])

<div class="card">
  <h3>Untuk minggu {{ $list['week_start']->translatedFormat('d M') }} – {{ $list['week_end']->translatedFormat('d M') }}</h3>
  <p class="small muted" style="margin-top:0">
    Perkiraan dari pemakaian 4 minggu terakhir{{ $list['factor_known'] ? ' dan pola minggu yang sama tahun lalu' : '' }}, ditambah stok minimum, dikurangi stok sekarang.
    Paling tepat dilihat setelah opname Minggu.
  </p>
  @if ($needed->isEmpty())
    <p class="center muted">Semua barang masih cukup untuk seminggu.</p>
  @else
    <table class="data-table">
      <thead><tr><th>Barang</th><th class="num">Stok</th><th class="num">Beli</th></tr></thead>
      <tbody>
        @foreach ($needed as $row)
          <tr>
            <td>{{ $row['item']->name }}</td>
            <td @class(['num', 'diff-minus' => $row['stock'] < 0])>{{ $q($row['stock']) }}</td>
            <td class="num"><strong>{{ $q($row['need']) }} {{ $row['item']->unit }}</strong></td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</div>
@endsection

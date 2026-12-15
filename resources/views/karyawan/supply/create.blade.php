@extends('layouts.karyawan')

@section('title', 'Minta Barang')
@section('container-class', 'narrow')

@section('content')
<h1>Minta Barang</h1>
@foreach (['items', 'note'] as $key)
  @error($key) <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror
@endforeach
@if ($errors->has('items.*'))
  <div class="flash flash-error" role="alert">{{ $errors->first('items.*') }}</div>
@endif

<div class="card">
  <p class="muted small" style="margin-top:0">
    Stasiun <strong>{{ $employee->station->name }}</strong> · gudang {{ $outlet?->name ?? '—' }}.
    Permintaan langsung masuk ke gudang dengan status <strong>Disiapkan</strong>; barang diserahkan ke kamu.
  </p>
  @if ($outlet === null)
    <p class="muted">Outlet kamu belum diatur. Hubungi admin.</p>
  @elseif ($items->isEmpty())
    <p class="muted">Belum ada barang untuk stasiun {{ $employee->station->name }}. Hubungi admin.</p>
  @else
    @if ($hasLast)
      <a class="btn btn-outline btn-sm" href="{{ route('karyawan.supply.create', ['ulangi' => 1]) }}">Ulangi permintaan terakhir</a>
    @endif
    <form method="post" action="{{ route('karyawan.supply.store') }}">
      @csrf
      <table class="data-table" style="margin-top:12px">
        <thead><tr><th>Barang</th><th class="num">Jumlah</th></tr></thead>
        <tbody>
          @foreach ($items as $item)
            @php($value = old("items.{$item->id}", isset($repeat[$item->id]) ? \App\Services\Stok\Quantity::format($repeat[$item->id]) : null))
            <tr>
              <td><label for="item-{{ $item->id }}" style="margin:0; font-weight:400">{{ $item->name }} <span class="muted small">({{ $item->unit }})</span></label></td>
              <td class="num">
                <input class="qty" id="item-{{ $item->id }}" type="number" name="items[{{ $item->id }}]" value="{{ $value }}"
                  min="0" step="0.01" inputmode="decimal" placeholder="0" aria-label="Jumlah {{ $item->name }} ({{ $item->unit }})">
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <label for="note">Catatan (opsional)</label>
      <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255" placeholder="mis. untuk persiapan OP">
      <button class="btn btn-block" type="submit">Kirim permintaan</button>
    </form>
  @endif
</div>
@endsection

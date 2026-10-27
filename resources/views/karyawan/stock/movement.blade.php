@extends('layouts.karyawan')

@php($isUsage = $type === \App\Enums\StockMovementType::Usage)
@section('title', $type->label())
@section('container-class', 'narrow')

@section('content')
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
@include('karyawan.stock.partials.nav', ['title' => $type->label().' · '.$outlet->shortName()])

<div class="card">
  <p class="muted small" style="margin-top:0">
    @if ($isUsage)
      Isi jumlah barang yang terpakai. Barang yang tidak dipakai biarkan kosong.
    @else
      Isi jumlah barang yang datang (dari supplier/gudang). Untuk barang dari outlet lain, gunakan menu Transfer.
    @endif
  </p>
  <form method="post" action="{{ route($isUsage ? 'karyawan.stock.usage.store' : 'karyawan.stock.in.store') }}">
    @csrf
    <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
    <label for="date">Tanggal</label>
    <select id="date" name="date">
      @foreach ($dates as $d)
        <option value="{{ $d->toDateString() }}" @selected(old('date') === $d->toDateString())>{{ $d->isToday() ? 'Hari ini' : 'Kemarin' }} · {{ $d->translatedFormat('l, d M') }}</option>
      @endforeach
    </select>

    @if ($shifts->isNotEmpty())
      <label for="outlet_shift_id">Shift</label>
      <select id="outlet_shift_id" name="outlet_shift_id">
        @foreach ($shifts as $shift)
          <option value="{{ $shift->id }}" @selected((int) old('outlet_shift_id', $currentShiftId) === $shift->id)>{{ $shift->label }}</option>
        @endforeach
      </select>
    @endif

    @if ($levels->isEmpty())
      <p class="muted">Belum ada barang stok. Hubungi admin.</p>
    @else
      <table class="data-table" style="margin-top:12px">
        <thead><tr><th>Barang</th><th class="num">Stok</th><th class="num">Jumlah</th></tr></thead>
        <tbody>
          @foreach ($levels as $row)
            @php($item = $row['item'])
            <tr>
              <td><label for="item-{{ $item->id }}" style="margin:0; font-weight:400">{{ $item->name }}</label></td>
              <td class="num small muted">{{ $q($row['level']?->quantity ?? 0) }} {{ $item->unit }}</td>
              <td class="num">
                <input class="qty" id="item-{{ $item->id }}" type="number" name="items[{{ $item->id }}]" value="{{ old("items.{$item->id}") }}"
                  min="0" step="0.01" inputmode="decimal" placeholder="0" aria-label="Jumlah {{ $item->name }} ({{ $item->unit }})">
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif

    <label for="note">Catatan (opsional)</label>
    <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255" placeholder="{{ $isUsage ? 'mis. shift pagi' : 'mis. nota supplier #123' }}">
    <button class="btn btn-block" type="submit">Simpan {{ strtolower($type->label()) }}</button>
  </form>
</div>
@endsection

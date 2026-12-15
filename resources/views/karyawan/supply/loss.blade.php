@extends('layouts.karyawan')

@section('title', 'Lapor Rusak/Buang')
@section('container-class', 'narrow')

@section('content')
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
<h1>Lapor Rusak/Buang</h1>
@foreach (['type', 'stock_item_id', 'quantity', 'reason', 'photo'] as $key)
  @error($key) <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror
@endforeach

<div class="card">
  <p class="muted small" style="margin-top:0">Stasiun <strong>{{ $employee->station->name }}</strong>. Laporkan barang yang sudah diterima dari gudang tapi tidak terpakai untuk penjualan.</p>
  @if ($items->isEmpty())
    <p class="muted">Belum ada barang untuk stasiun {{ $employee->station->name }}. Hubungi admin.</p>
  @else
    <form method="post" action="{{ route('karyawan.supply.loss.store') }}" enctype="multipart/form-data">
      @csrf
      <fieldset style="border:0; padding:0; margin:0">
        <legend style="font-weight:600; margin-bottom:6px">Jenis</legend>
        <div class="grid-2">
          @foreach (\App\Enums\StockLossType::cases() as $type)
            <label style="display:block; border:1px solid var(--line); border-radius:10px; padding:10px; margin:0; font-weight:400; cursor:pointer">
              <input type="radio" name="type" value="{{ $type->value }}" required @checked(old('type') === $type->value)>
              <strong>{{ $type->label() }}</strong>
              <span class="small muted" style="display:block">{{ $type->description() }}</span>
            </label>
          @endforeach
        </div>
      </fieldset>

      <label for="stock_item_id">Barang</label>
      <select id="stock_item_id" name="stock_item_id" required>
        <option value="">Pilih barang</option>
        @foreach ($items as $item)
          <option value="{{ $item->id }}" @selected((int) old('stock_item_id') === $item->id)>{{ $item->name }} ({{ $item->unit }})</option>
        @endforeach
      </select>

      <label for="quantity">Jumlah</label>
      <input id="quantity" type="number" name="quantity" value="{{ old('quantity') }}" min="0.01" step="0.01" inputmode="decimal" required>

      <label for="reason">Alasan</label>
      <textarea id="reason" name="reason" rows="3" maxlength="500" required style="width:100%; padding:11px 12px; font:inherit; border:1.5px solid var(--line); border-radius:10px; box-sizing:border-box" placeholder="mis. gelas jatuh saat dibawa ke meja 4">{{ old('reason') }}</textarea>

      <label for="photo">Foto bukti</label>
      <input id="photo" type="file" name="photo" accept="image/*" capture="environment" required>

      <button class="btn btn-block" type="submit">Kirim laporan</button>
    </form>
  @endif
</div>

<div class="card">
  <h3>Laporan terakhir</h3>
  @forelse ($recent as $loss)
    <div @if (! $loop->first) style="border-top:1px solid var(--line); padding-top:8px; margin-top:8px" @endif>
      <strong>{{ $loss->item->name }} {{ $q($loss->quantity) }} {{ $loss->item->unit }}</strong>
      <span @class(['badge', 'badge-danger' => $loss->type === \App\Enums\StockLossType::Spoiled, 'badge-warn' => $loss->type === \App\Enums\StockLossType::Wasted])>{{ $loss->type->label() }}</span>
      <div class="small muted">{{ $loss->created_at->translatedFormat('l, d M H:i') }}</div>
      <div class="small">{{ $loss->reason }}</div>
    </div>
  @empty
    <p class="muted">Belum ada laporan.</p>
  @endforelse
</div>
@endsection

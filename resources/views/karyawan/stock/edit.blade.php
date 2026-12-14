@extends('layouts.karyawan')

@section('title', 'Atur stok')
@section('container-class', 'narrow')

@section('content')
<h1>Atur stok {{ $item->name }}</h1>
@foreach ($errors->all() as $message)
  <div class="flash flash-error" role="alert">{{ $message }}</div>
@endforeach

<div class="card">
  <p style="margin-top:0"><strong>{{ $outlet->name }}</strong> · stok tercatat {{ \App\Services\Stok\Quantity::format($quantity) }} {{ $item->unit }}</p>
  <div class="flash flash-info">Untuk koreksi stok saja. Barang datang tetap dicatat di Barang masuk. Setiap perubahan di sini dilaporkan ke admin beserta nama dan alasanmu.</div>
  <form method="post" action="{{ route('karyawan.stock.update', $item) }}">
    @csrf @method('PUT')
    <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
    <label for="quantity">Stok sebenarnya ({{ $item->unit }})</label>
    <input id="quantity" type="number" name="quantity" value="{{ old('quantity') }}" min="0" max="999999" step="0.01" inputmode="decimal" required>
    <label for="reason">Alasan</label>
    <input id="reason" type="text" name="reason" value="{{ old('reason') }}" maxlength="255" required placeholder="mis. salah input barang masuk">
    <button class="btn btn-block" type="submit">Simpan perubahan</button>
  </form>
  <p class="center" style="margin-bottom:0"><a href="{{ route('karyawan.stock.index') }}">Batal</a></p>
</div>
@endsection

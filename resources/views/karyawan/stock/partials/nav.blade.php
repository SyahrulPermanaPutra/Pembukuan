{{-- Sub-menu stok + outlet yang sedang dikelola --}}
<div class="toolbar">
  <h1 style="margin:0 auto 0 0">{{ $title }}</h1>
  <form method="get" class="toolbar" style="margin:0">
    <select name="outlet" onchange="this.form.submit()" aria-label="Outlet">
      @foreach (auth('employee')->user()->stockOutlets()->where('is_active', true)->orderBy('sort_order')->pluck('outlets.name', 'outlets.id') as $id => $name)
        <option value="{{ $id }}" @selected($id === $outlet->id)>{{ $name }}</option>
      @endforeach
    </select>
  </form>
</div>
<nav class="subnav" aria-label="Menu stok">
  <a href="{{ route('karyawan.stock.index') }}" @class(['active' => request()->routeIs('karyawan.stock.index')])>Ringkasan</a>
  <a href="{{ route('karyawan.stock.in') }}" @class(['active' => request()->routeIs('karyawan.stock.in')])>Barang masuk</a>
  <a href="{{ route('karyawan.stock.transfers') }}" @class(['active' => request()->routeIs('karyawan.stock.transfers')])>Transfer</a>
  <a href="{{ route('karyawan.stock.shopping') }}" @class(['active' => request()->routeIs('karyawan.stock.shopping')])>Belanja Senin</a>
  <a href="{{ route('karyawan.stock.count') }}" @class(['active' => request()->routeIs('karyawan.stock.count')])>Opname</a>
  @if (app(\App\Services\Stok\DeganDailyRecap::class)->allowedFor(auth('employee')->user()))
    <a href="{{ route('karyawan.stock.degan-recap') }}" @class(['active' => request()->routeIs('karyawan.stock.degan-recap')])>Rekap Degan</a>
  @endif
</nav>
@foreach (['items', 'stock', 'to_outlet_id', 'date', 'outlet_id'] as $key)
  @error($key) <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror
@endforeach
@if ($errors->has('items.*'))
  <div class="flash flash-error" role="alert">{{ $errors->first('items.*') }}</div>
@endif

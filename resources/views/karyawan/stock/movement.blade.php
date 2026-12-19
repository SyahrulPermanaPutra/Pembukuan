@extends('layouts.karyawan')

@section('title', $type->label())
@section('container-class', 'narrow')

@section('content')
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
@include('karyawan.stock.partials.nav', ['title' => $type->label().' · '.$outlet->shortName()])

<div class="card">
  <p class="muted small" style="margin-top:0">
    Isi jumlah barang yang datang (dari supplier/gudang). Untuk barang dari outlet lain, gunakan menu Transfer.
  </p>
  <form method="post" action="{{ route('karyawan.stock.in.store') }}">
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
      {{-- Mode nota: JS menyembunyikan barang yang belum diisi; tambah barang lewat kotak pilih (klik = daftar semua barang per kategori).
           Tanpa JS: semua barang tampil per kategori. --}}
      <label for="item-picker" style="margin-top:12px">Barang yang datang</label>
      <div class="picker" data-picker hidden>
        <input id="item-picker" type="search" placeholder="Klik untuk lihat semua barang, atau ketik nama/kategori" autocomplete="off">
        <div class="picker-list" data-picker-list hidden></div>
      </div>
      <table class="data-table nota-table" style="margin-top:12px">
        <thead><tr><th>Barang</th><th class="num">Stok</th><th class="num">Jumlah</th><th class="nota-del-col" hidden></th></tr></thead>
        <tbody>
          @foreach (\App\Models\StockCategory::group($levels, fn ($row) => $row['item']) as $category => $rows)
            <tr class="cat-row" data-cat-row><th colspan="3">{{ $category }}</th></tr>
            @foreach ($rows as $row)
              @php($item = $row['item'])
              <tr data-item="{{ $item->id }}" data-name="{{ $item->name }}" data-unit="{{ $item->unit }}" data-cat="{{ $category }}" data-stock="{{ $q($row['level']?->quantity ?? 0) }}">
                <td><label for="item-{{ $item->id }}" style="margin:0; font-weight:400">{{ $item->name }}</label></td>
                <td class="num small muted">{{ $q($row['level']?->quantity ?? 0) }} {{ $item->unit }}</td>
                <td class="num">
                  <input class="qty" id="item-{{ $item->id }}" type="number" name="items[{{ $item->id }}]" value="{{ old("items.{$item->id}") }}"
                    min="0" step="0.01" inputmode="decimal" placeholder="0" aria-label="Jumlah {{ $item->name }} ({{ $item->unit }})">
                </td>
                <td class="nota-del-col" hidden><button type="button" class="nota-del" data-remove aria-label="Hapus {{ $item->name }}">&times;</button></td>
              </tr>
            @endforeach
          @endforeach
        </tbody>
      </table>
      <p class="muted small" data-nota-empty hidden>Belum ada barang. Klik kotak di atas untuk memilih barang yang datang.</p>
    @endif

    <label for="note">Catatan (opsional)</label>
    <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255" placeholder="mis. nota supplier #123">
    <button class="btn btn-block" type="submit">Simpan {{ strtolower($type->label()) }}</button>
  </form>
</div>
<script>
  // Mode nota barang masuk: hanya barang yang diisi yang tampil; kotak pilih menampilkan sisa barang per kategori.
  (() => {
    const picker = document.querySelector('[data-picker]');
    if (!picker) return;
    const search = picker.querySelector('input'), list = picker.querySelector('[data-picker-list]');
    const tbody = document.querySelector('.nota-table tbody'), empty = document.querySelector('[data-nota-empty]');
    const rows = [...tbody.querySelectorAll('tr[data-item]')];
    const filled = row => row.querySelector('.qty').value !== '';
    picker.hidden = false;
    document.querySelectorAll('.nota-del-col').forEach(el => el.hidden = false);
    tbody.querySelectorAll('[data-cat-row]').forEach(el => el.remove());
    rows.forEach(row => row.hidden = !filled(row));
    const refresh = () => { empty.hidden = rows.some(row => !row.hidden); tbody.closest('table').hidden = !empty.hidden; };
    const render = () => {
      // Tiap kata cukup ada di nama atau kategori, urutan bebas ("susu uht" = "UHT ... Susu").
      const words = search.value.toLowerCase().split(/\s+/).filter(Boolean), term = words.join(' ');
      list.replaceChildren();
      let cat = null, shown = 0;
      rows.filter(row => row.hidden && words.every(w => (row.dataset.name + ' ' + row.dataset.cat).toLowerCase().includes(w))).forEach(row => {
        if (row.dataset.cat !== cat) {
          cat = row.dataset.cat;
          list.appendChild(Object.assign(document.createElement('div'), { className: 'picker-cat', textContent: cat }));
        }
        const btn = Object.assign(document.createElement('button'), { type: 'button', className: 'picker-item' });
        btn.append(row.dataset.name + ' ', Object.assign(document.createElement('span'), { className: 'muted small', textContent: `(${row.dataset.unit}) · stok ${row.dataset.stock}` }));
        btn.addEventListener('click', () => add(row));
        list.appendChild(btn);
        shown++;
      });
      if (!shown) list.appendChild(Object.assign(document.createElement('p'), { className: 'muted small picker-none',
        textContent: term ? 'Barang tidak ada. Cek ejaan, atau minta admin menambahkannya di menu Barang.' : 'Semua barang sudah ditambahkan.' }));
      list.hidden = false;
    };
    const add = row => {
      row.hidden = false;
      tbody.appendChild(row);
      search.value = '';
      list.hidden = true;
      refresh();
      row.querySelector('.qty').focus();
    };
    search.addEventListener('focus', render);
    search.addEventListener('input', render);
    search.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); list.querySelector('.picker-item')?.click(); }
      if (e.key === 'Escape') { e.preventDefault(); list.hidden = true; }
    });
    document.addEventListener('click', e => { if (!picker.contains(e.target)) list.hidden = true; });
    tbody.addEventListener('click', e => {
      const del = e.target.closest('[data-remove]');
      if (!del) return;
      const row = del.closest('tr');
      row.querySelector('.qty').value = '';
      row.hidden = true;
      refresh();
    });
    refresh();
  })();
</script>
@endsection

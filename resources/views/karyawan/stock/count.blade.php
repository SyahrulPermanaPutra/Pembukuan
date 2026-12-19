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
      <label for="count-search">Cari barang</label>
      <input id="count-search" type="search" placeholder="Ketik nama barang atau kategori" autocomplete="off">
      <p class="small muted" data-count-total hidden></p>
      @foreach (\App\Models\StockCategory::group($items) as $category => $group)
        <details class="count-group" open data-count-group>
          <summary><span>{{ $category }}</span> <span class="count-progress" data-progress>{{ $group->count() }} barang</span></summary>
          <table class="data-table">
            <tbody>
              @foreach ($group as $item)
                <tr data-search="{{ mb_strtolower($item->name.' '.$category) }}">
                  <td><label for="item-{{ $item->id }}" style="margin:0; font-weight:400">{{ $item->name }} <span class="small muted">({{ $item->unit }})</span></label></td>
                  <td class="num">
                    <input class="qty" id="item-{{ $item->id }}" type="number" name="items[{{ $item->id }}]" value="{{ old("items.{$item->id}") }}"
                      min="0" step="0.01" inputmode="decimal" required aria-label="Jumlah fisik {{ $item->name }} ({{ $item->unit }})">
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </details>
      @endforeach
      <p class="muted small" data-count-none hidden>Barang tidak ditemukan.</p>
      <label for="note">Catatan (opsional)</label>
      <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255">
      <button class="btn btn-block" type="submit" data-count-submit>Simpan opname</button>
    </form>
  </div>
@endif
<script>
  // Opname per kategori: kelompok dilipat, progres "x/y diisi"; saat simpan, kelompok yang masih kosong dibuka.
  (() => {
    const groups = [...document.querySelectorAll('[data-count-group]')];
    if (!groups.length) return;
    const search = document.getElementById('count-search'), total = document.querySelector('[data-count-total]');
    const inputs = group => [...group.querySelectorAll('.qty')];
    const progress = () => {
      let done = 0, all = 0;
      groups.forEach(group => {
        const n = inputs(group).filter(i => i.value !== '').length, size = inputs(group).length;
        const el = group.querySelector('[data-progress]');
        el.textContent = n === size ? `Selesai ${n}/${size}` : `${n}/${size} diisi`;
        el.classList.toggle('done', n === size);
        done += n; all += size;
      });
      total.hidden = false;
      total.textContent = `Terisi ${done} dari ${all} barang.`;
    };
    groups.forEach(group => group.open = false);
    groups.find(group => inputs(group).some(i => i.value === ''))?.setAttribute('open', '');
    groups[0].closest('form').addEventListener('input', progress);
    search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    search.addEventListener('input', () => {
      const words = search.value.toLowerCase().split(/\s+/).filter(Boolean), term = words.join(' ');
      let shown = 0;
      groups.forEach(group => {
        let match = 0;
        group.querySelectorAll('tr[data-search]').forEach(row => { row.hidden = !words.every(w => row.dataset.search.includes(w)); match += row.hidden ? 0 : 1; });
        group.hidden = match === 0;
        group.open = term !== '' && match > 0;
        shown += match;
      });
      document.querySelector('[data-count-none]').hidden = shown > 0;
    });
    // Sebelum validasi browser: buka kelompok yang masih ada isian kosong (isian di kelompok terlipat tidak bisa difokuskan).
    document.querySelector('[data-count-submit]').addEventListener('click', () => {
      if (search.value) { search.value = ''; search.dispatchEvent(new Event('input')); }
      groups.forEach(group => { if (inputs(group).some(i => i.value === '')) group.open = true; });
    });
    progress();
  })();
</script>
@endsection

@extends('layouts.karyawan')

@section('title', 'Rekap Pembukuan')
@section('container-class', 'narrow')

@section('content')
@php($rp = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.'))
<div class="toolbar">
  <h1 style="margin:0 auto 0 0">Rekap Pembukuan</h1>
  <form method="get" class="toolbar" style="margin:0">
    <select name="outlet" onchange="this.form.submit()" aria-label="Outlet">
      @foreach ($outlets as $o)<option value="{{ $o->id }}" @selected($o->id === $outlet->id)>{{ $o->name }}</option>@endforeach
    </select>
  </form>
</div>

@foreach (['staff', 'outlet_id', 'shift_key', 'outlet_shift_id', 'items', 'daily_count'] as $key)
  @error($key) <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror
@endforeach

@php($when = fn ($t) => $t->isSameDay(now()) ? $t->format('H:i') : $t->translatedFormat('D d M H:i'))
<div class="card">
  <h3>Shift {{ $outlet->name }}</h3>
  @if ($statuses === [])
    <p class="small muted">Outlet ini belum punya shift yang wajib direkap.</p>
  @endif
  <div class="recap-shifts" role="radiogroup" aria-label="Pilih shift">
    @foreach ($statuses as $st)
      @php($key = $st['shift']->id.'|'.$st['date'])
      @php($selectable = in_array($st['status'], ['open', 'late'], true))
      <label @class(['recap-shift', 'disabled' => ! $selectable])>
        @if ($selectable)
          <input type="radio" name="shift_key" value="{{ $key }}" form="recap-form" @checked($selected && $selected['shift']->id.'|'.$selected['date'] === $key)
                 onchange="location.href='{{ route('karyawan.recap.create', ['outlet' => $outlet->id]) }}&shift=' + encodeURIComponent(this.value)">
        @endif
        <span>
          <strong>{{ $st['shift']->label }}</strong>
          <small class="muted">{{ \Illuminate\Support\Carbon::parse($st['date'])->translatedFormat('D, d M') }} · {{ $st['shift']->startsAt() }}–{{ $st['shift']->endsAt() }}</small>
          <small class="recap-status">
            @switch($st['status'])
              @case('recapped')
                <span class="badge badge-muted">✓ Sudah direkap</span> oleh {{ $st['entry']->submitter?->code ?? 'admin' }} · {{ $when($st['entry']->created_at) }}
                @break
              @case('open')
                <span class="badge badge-ok">Bisa direkap</span> sampai {{ $when($st['closes_at']) }}
                @break
              @case('late')
                <span class="badge badge-warn">Susulan · ditinjau admin</span> sampai {{ $when($st['late_closes_at']) }}
                @break
              @case('upcoming')
                <span class="badge badge-muted">Belum dibuka</span> dibuka pukul {{ $when($st['opens_at']) }}
                @break
              @default
                <span class="badge badge-danger">Ditutup</span> hubungi admin untuk mengisi dari panel
            @endswitch
          </small>
        </span>
      </label>
    @endforeach
  </div>
  <p class="small muted" style="margin-bottom:0">Satu shift hanya direkap sekali. Rekap lewat dari batas normal tetap bisa dikirim sebagai susulan dan ditinjau admin.</p>
</div>

@if ($selected)
  <form method="post" action="{{ route('karyawan.recap.store') }}" autocomplete="off" id="recap-form">
    @csrf
    <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
    <input type="hidden" name="latitude" id="lat">
    <input type="hidden" name="longitude" id="lng">
    <input type="hidden" name="accuracy" id="acc">

    <div class="card">
      <h3>Jam kerja</h3>
      <div class="form-row">
        <div>
          <label for="start_time">Jam mulai</label>
          <input id="start_time" type="time" name="start_time" value="{{ old('start_time', $selected['shift']->startsAt()) }}" required>
          @error('start_time') <p class="err">{{ $message }}</p> @enderror
        </div>
        <div>
          <label for="end_time">Jam selesai</label>
          <input id="end_time" type="time" name="end_time" value="{{ old('end_time', $selected['shift']->endsAt()) }}" required>
          @error('end_time') <p class="err">{{ $message }}</p> @enderror
        </div>
      </div>
    </div>

    <div class="card">
      <h3>Penjualan &amp; penerimaan</h3>
      <label for="transaksi">Total transaksi @if (is_array($pos))<span class="badge badge-ok">dari POS</span>@endif</label>
      @if (is_array($pos))
        {{-- Angka POS dipakai server saat rekap dikirim (diambil ulang); input ini hanya untuk menghitung selisih. --}}
        <input type="text" class="money" id="transaksi" name="transaksi" inputmode="numeric" value="{{ $pos['transaksi'] }}" readonly>
        <p class="small muted" style="margin-top:4px">{{ $pos['count'] }} transaksi di POS. Diambil ulang otomatis saat rekap dikirim.
          @if ($pos['open'])<strong>Tutup shift di POS dulu sebelum kirim rekap.</strong>@endif</p>
      @else
        <input type="text" class="money" id="transaksi" name="transaksi" inputmode="numeric" placeholder="0" value="{{ old('transaksi') }}" required>
        @if (is_string($pos))<p class="small muted" style="margin-top:4px">Belum bisa ambil dari POS: {{ $pos }} Isi manual dari laporan POS; rekap akan ditinjau admin.</p>@endif
      @endif
      @error('transaksi') <p class="err">{{ $message }}</p> @enderror
      <div class="form-row">
        @foreach ($receiptFields as $name => $label)
          {{-- Online food dari POS (diambil ulang saat dikirim); admin mengecek di aplikasinya. --}}
          @php($fromPos = is_array($pos) && array_key_exists($name, \App\Models\BookkeepingEntry::ONLINE_FIELDS))
          <div>
            <label for="{{ $name }}">{{ $label }} @if ($fromPos)<span class="badge badge-ok">dari POS</span>@endif</label>
            @if ($fromPos)
              <input type="text" class="money" id="{{ $name }}" name="{{ $name }}" inputmode="numeric" value="{{ \App\Services\Kasir\PosSales::onlineAmounts($pos['payments'])[$name] }}" readonly>
            @else
              <input type="text" class="money" id="{{ $name }}" name="{{ $name }}" inputmode="numeric" placeholder="0" value="{{ old($name) }}">
            @endif
            @error($name) <p class="err">{{ $message }}</p> @enderror
          </div>
        @endforeach
      </div>
      <div class="recap-selisih" id="sel"><span>Selisih</span><output id="selv">Rp 0</output></div>
    </div>

    @php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
    @if ($usageItems->isNotEmpty())
      <div class="card">
        <h3>Pemakaian stok shift ini</h3>
        <p class="small muted" style="margin-top:0">Isi jumlah barang yang terpakai selama shift. Barang yang tidak dipakai biarkan kosong.</p>
        @error('usage.*') <p class="err">{{ $message }}</p> @enderror
        <table class="data-table">
          <thead><tr><th>Barang</th><th class="num">Stok</th><th class="num">Terpakai</th></tr></thead>
          <tbody>
            @foreach ($usageItems as $row)
              @php($item = $row['item'])
              <tr>
                <td><label for="usage-{{ $item->id }}" style="margin:0; font-weight:400">{{ $item->name }}</label></td>
                <td class="num small muted">{{ $q($row['quantity']) }} {{ $item->unit }}</td>
                <td class="num"><input class="qty" id="usage-{{ $item->id }}" type="number" name="usage[{{ $item->id }}]" value="{{ old("usage.{$item->id}") }}"
                  min="0" step="0.01" inputmode="decimal" placeholder="0" aria-label="Pemakaian {{ $item->name }} ({{ $item->unit }})"></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif

    @if ($dailyCountItems->isNotEmpty())
      <details class="card" @if (array_filter(old('daily_count', []), 'filled')) open @endif>
        <summary style="cursor:pointer"><strong>Hitung fisik degan</strong> <span class="small muted">· isi hanya bila ada arahan owner/admin/PIC</span></summary>
        <p class="small muted">Stok di bawah akan disetel ke jumlah yang kamu hitung (setelah pemakaian shift ini). Biarkan kosong bila tidak diminta.</p>
        @error('daily_count.*') <p class="err">{{ $message }}</p> @enderror
        <table class="data-table">
          <thead><tr><th>Barang</th><th class="num">Stok sistem</th><th class="num">Fisik</th></tr></thead>
          <tbody>
            @foreach ($dailyCountItems as $row)
              @php($item = $row['item'])
              <tr>
                <td><label for="count-{{ $item->id }}" style="margin:0; font-weight:400">{{ $item->name }}</label></td>
                <td class="num small muted">{{ $q($row['quantity']) }} {{ $item->unit }}</td>
                <td class="num"><input class="qty" id="count-{{ $item->id }}" type="number" name="daily_count[{{ $item->id }}]" value="{{ old("daily_count.{$item->id}") }}"
                  min="0" step="0.01" inputmode="decimal" aria-label="Jumlah fisik {{ $item->name }} ({{ $item->unit }})"></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </details>
    @endif

    <div class="card">
      <h3>Petugas shift</h3>
      <p class="small muted" style="margin-top:0">
        Kamu (<strong>{{ $employee->code }}</strong>) otomatis tercatat sebagai petugas. Rekan yang bertugas bersamamu mengisi kode &amp; PIN masing-masing di sini.
        @if ($scheduled->isNotEmpty())
          Terjadwal: <strong>{{ $scheduled->pluck('code')->implode(', ') }}</strong>.
        @else
          Belum ada yang terjadwal di shift ini; rekap tetap bisa dikirim dan akan ditinjau admin.
        @endif
      </p>
      @php($rows = max($coworkers->count(), count(old('staff', []))))
      <div id="staff">
        @for ($i = 0; $i < $rows; $i++)
          <div class="form-row staff-row">
            <div>
              <label for="staff-{{ $i }}-code">Kode rekan</label>
              <input type="text" id="staff-{{ $i }}-code" name="staff[{{ $i }}][code]" value="{{ old("staff.$i.code", $coworkers[$i]->code ?? '') }}" autocapitalize="characters" style="text-transform:uppercase">
              @error("staff.$i.code") <p class="err">{{ $message }}</p> @enderror
            </div>
            <div>
              <label for="staff-{{ $i }}-pin">PIN rekan</label>
              <input id="staff-{{ $i }}-pin" type="password" name="staff[{{ $i }}][pin]" inputmode="numeric" autocomplete="off">
              @error("staff.$i.pin") <p class="err">{{ $message }}</p> @enderror
            </div>
          </div>
        @endfor
      </div>
      <button type="button" class="btn btn-outline btn-sm" id="add-staff" style="margin-top:8px">+ Tambah rekan</button>
    </div>

    <p class="small muted" id="loc-status" role="status">Mengambil lokasi HP… (dipakai untuk memastikan rekap dikirim dari outlet)</p>
    <button class="btn btn-block" type="submit">Simpan pembukuan</button>
  </form>
@endif

@if ($mine->isNotEmpty())
  <div class="card" style="margin-top:16px">
    <h3>Shift yang tercatat atas namamu</h3>
    <table class="data-table">
      <thead><tr><th>Tanggal</th><th>Outlet · shift</th><th>Status</th></tr></thead>
      <tbody>
        @foreach ($mine as $row)
          <tr>
            <td>{{ $row->work_date->translatedFormat('D, d M') }}</td>
            <td>{{ $row->entry->outlet->name }} · {{ $row->entry->outletShift->label }}
              <span class="small muted">· dikirim {{ $row->entry->submitter?->code ?? 'admin' }}</span></td>
            <td>@if ($row->entry->is_flagged)<span class="badge badge-warn">Ditinjau admin</span>@else<span class="badge">Tercatat</span>@endif</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@endif

<script>
  (function () {
    const form = document.getElementById('recap-form');
    if (!form) return;

    const nf = new Intl.NumberFormat('id-ID');
    const val = el => parseInt(el.value.replace(/\D/g, '') || '0', 10);
    const receipts = @json(array_keys($receiptFields));
    function recalc() {
      const d = receipts.reduce((s, id) => s + val(document.getElementById(id)), 0) - val(document.getElementById('transaksi'));
      document.getElementById('selv').textContent = (d < 0 ? '-Rp ' : 'Rp ') + nf.format(Math.abs(d));
      document.getElementById('sel').className = 'recap-selisih ' + (d === 0 ? 'zero' : 'off');
    }
    form.querySelectorAll('input.money').forEach(el => {
      const fmt = () => { el.value = el.value.trim() === '' ? '' : nf.format(val(el)); recalc(); };
      el.addEventListener('input', fmt);
      fmt();
    });

    // Kolom pembayaran non-tunai yang masih kosong: tanya dulu sebelum dikirim (isi 0 bila memang tidak ada).
    // Online food dari POS (readonly) tidak ditanyakan.
    const mustFill = @json(collect(array_keys(\App\Models\BookkeepingEntry::NON_CASH_FIELDS))->mapWithKeys(fn ($f) => [$f => $receiptFields[$f]]));
    form.addEventListener('submit', e => {
      const empty = Object.keys(mustFill).filter(id => !document.getElementById(id).readOnly && document.getElementById(id).value.trim() === '');
      if (empty.length === 0) return;
      const names = empty.map(id => mustFill[id]).join(', ');
      if (!confirm(`${names} belum diisi.\n\nKalau memang tidak ada penjualan, isi 0.\nTetap kirim dengan Rp0?`)) {
        e.preventDefault();
        document.getElementById(empty[0]).focus();
      }
    });

    // Rekan tambahan (maks. 5)
    document.getElementById('add-staff').addEventListener('click', () => {
      const box = document.getElementById('staff');
      const i = box.children.length;
      if (i >= 5) return;
      box.insertAdjacentHTML('beforeend',
        `<div class="form-row staff-row"><div><label for="staff-${i}-code">Kode rekan</label>` +
        `<input type="text" id="staff-${i}-code" name="staff[${i}][code]" autocapitalize="characters" style="text-transform:uppercase"></div>` +
        `<div><label for="staff-${i}-pin">PIN rekan</label><input id="staff-${i}-pin" type="password" name="staff[${i}][pin]" inputmode="numeric" autocomplete="off"></div></div>`);
      document.getElementById(`staff-${i}-code`).focus();
    });

    // Lokasi HP: dikirim bersama rekap; bila tidak diizinkan, rekap tetap bisa dikirim tetapi ditinjau admin.
    const status = document.getElementById('loc-status');
    if (!navigator.geolocation) {
      status.textContent = 'HP tidak mendukung lokasi — rekap akan ditinjau admin.';
      return;
    }
    navigator.geolocation.getCurrentPosition(pos => {
      document.getElementById('lat').value = pos.coords.latitude;
      document.getElementById('lng').value = pos.coords.longitude;
      document.getElementById('acc').value = pos.coords.accuracy;
      status.textContent = 'Lokasi HP terbaca (±' + Math.round(pos.coords.accuracy) + ' m).';
    }, () => {
      status.textContent = 'Lokasi tidak diizinkan — rekap tetap bisa dikirim, tetapi akan ditinjau admin. Izinkan lokasi di browser agar langsung tercatat.';
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
  })();
</script>
@endsection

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

@foreach (['staff', 'outlet_id', 'shift_key', 'outlet_shift_id'] as $key)
  @error($key) <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror
@endforeach

@if (! $selected)
  <div class="card center">
    <strong>Belum ada shift {{ $outlet->name }} yang bisa direkap sekarang.</strong>
    <p class="small muted">Rekap dibuka {{ config('kasir.recap_opens_before_end_minutes') }} menit sebelum shift selesai sampai {{ config('kasir.recap_grace_minutes') / 60 }} jam sesudahnya{{ config('kasir.late_recap_until') ? ', lalu masih bisa disusulkan sampai pukul '.config('kasir.late_recap_until').' hari berikutnya' : '' }}. Satu shift hanya direkap sekali.</p>
  </div>
@else
  <form method="post" action="{{ route('karyawan.recap.store') }}" autocomplete="off" id="recap-form">
    @csrf
    <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
    <input type="hidden" name="latitude" id="lat">
    <input type="hidden" name="longitude" id="lng">
    <input type="hidden" name="accuracy" id="acc">

    <div class="card">
      <h3>Shift</h3>
      <div class="recap-shifts" role="radiogroup" aria-label="Pilih shift">
        @foreach ($openShifts as $open)
          @php($key = $open['shift']->id.'|'.$open['date'])
          <label class="recap-shift">
            <input type="radio" name="shift_key" value="{{ $key }}" @checked($selected['shift']->id.'|'.$selected['date'] === $key)
                   onchange="location.href='{{ route('karyawan.recap.create', ['outlet' => $outlet->id]) }}&shift=' + encodeURIComponent(this.value)">
            <span>
              <strong>{{ $open['shift']->label }}</strong>
              @if ($open['late'])<span class="badge badge-warn">susulan · ditinjau admin</span>@endif
              <small class="muted">{{ \Illuminate\Support\Carbon::parse($open['date'])->translatedFormat('D, d M') }} · {{ $open['shift']->startsAt() }}–{{ $open['shift']->endsAt() }}</small>
            </span>
          </label>
        @endforeach
      </div>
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
      <label for="transaksi">Total transaksi</label>
      <input type="text" class="money" id="transaksi" name="transaksi" inputmode="numeric" placeholder="0" value="{{ old('transaksi') }}" required>
      @error('transaksi') <p class="err">{{ $message }}</p> @enderror
      <div class="form-row">
        @foreach ($receiptFields as $name => $label)
          <div>
            <label for="{{ $name }}">{{ $label }}</label>
            <input type="text" class="money" id="{{ $name }}" name="{{ $name }}" inputmode="numeric" placeholder="0" value="{{ old($name) }}">
            @error($name) <p class="err">{{ $message }}</p> @enderror
          </div>
        @endforeach
      </div>
      <div class="recap-selisih" id="sel"><span>Selisih</span><output id="selv">Rp 0</output></div>
    </div>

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
              <span class="small muted">· dikirim {{ $row->entry->submitter?->code ?? 'tablet/admin' }}</span></td>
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

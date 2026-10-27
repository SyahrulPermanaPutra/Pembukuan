@extends('layouts.karyawan')

@section('title', 'Absensi')
@section('container-class', 'narrow')

@section('content')
@php($time = fn ($t) => $t->format('H:i'))
<h1>Absensi</h1>

@foreach (['type', 'shift_key'] as $key)
  @error($key) <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror
@endforeach

<p class="small muted" id="loc-status" role="status">Mengambil lokasi HP… (dipakai untuk memastikan absen dari outlet)</p>

@if ($activeCheckInMessage)
  <div class="flash flash-error" role="status">{{ $activeCheckInMessage }}</div>
@endif

@if ($shifts === [])
  <div class="card center">
    <strong>Tidak ada shift terjadwal untukmu saat ini.</strong>
    <p class="small muted">Absen masuk dibuka {{ config('absensi.check_in_opens_before_minutes') }} menit sebelum shift mulai. Lihat <a href="{{ route('karyawan.schedule') }}">Jadwal Saya</a>.</p>
  </div>
@endif

@foreach ($shifts as $s)
  @php($key = $s['shift']->id.'|'.$s['date'])
  <div class="card">
    <h3 style="margin-bottom:4px">{{ $s['shift']->label }} · {{ $s['outlet']->name }}</h3>
    <p class="small muted" style="margin-top:0">
      {{ \Illuminate\Support\Carbon::parse($s['date'])->translatedFormat('l, d M') }} · {{ $time($s['starts_at']) }}–{{ $time($s['ends_at']) }}
      @unless ($s['slot'])<span class="badge badge-warn">tanpa jadwal · ditinjau admin</span>@endunless
    </p>

    <table class="data-table">
      <tbody>
        @foreach (['check_in' => 'Masuk', 'check_out' => 'Pulang'] as $field => $label)
          @php($rec = $s[$field])
          <tr>
            <td>{{ $label }}</td>
            <td>
              @if ($rec)
                <strong>{{ $time($rec->recorded_at) }}</strong>
                @if ($rec->timingLabel())<span class="badge badge-warn">{{ $rec->timingLabel() }}</span>@endif
                @include('karyawan.partials.attendance-review', ['attendance' => $rec])
              @else
                <span class="muted">belum</span>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>

    @if ($s['blocked_reason'] && $s['blocked_reason'] !== $activeCheckInMessage)
      <p class="small muted">{{ $s['blocked_reason'] }}</p>
    @endif

    @if ($s['can_check_in'] || $s['can_check_out'])
      <form method="post" action="{{ route('karyawan.attendance.store') }}" class="attendance-form" style="margin-top:12px">
        @csrf
        <input type="hidden" name="shift_key" value="{{ $key }}">
        <input type="hidden" name="type" value="{{ $s['can_check_in'] ? 'check_in' : 'check_out' }}">
        <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy">
        <button class="btn btn-block" type="submit" disabled data-label="{{ $s['can_check_in'] ? 'Absen masuk' : 'Absen pulang' }}">Menunggu lokasi HP…</button>
      </form>
    @elseif (! $s['check_in'] && ! $s['blocked_reason'])
      <p class="small muted">Absen masuk dibuka pukul {{ $time($s['starts_at']->subMinutes((int) config('absensi.check_in_opens_before_minutes'))) }}.</p>
    @endif
    @if ($s['can_cancel'])
      <form method="post" action="{{ route('karyawan.attendance.cancel', $s['check_in']) }}" style="margin-top:8px"
            data-confirm="Batalkan absen masuk {{ $s['shift']->label }} {{ $s['outlet']->name }}?" onsubmit="return confirm(this.dataset.confirm)">
        @csrf
        <button class="btn btn-outline btn-block" type="submit">Salah outlet? Batalkan absen masuk</button>
        <p class="small muted" style="margin:4px 0 0">Bisa sampai pukul {{ $time($s['check_in']->recorded_at->addMinutes((int) config('absensi.cancel_window_minutes'))) }}.</p>
      </form>
    @endif
  </div>
@endforeach

<details class="card">
  <summary><strong>Tidak ada di jadwal?</strong> <span class="small muted">(mis. menggantikan teman)</span></summary>
  <p class="small muted">Absen tetap tercatat, tetapi ditinjau admin. Bila kamu menggantikan teman, sebaiknya ajukan perubahan jadwal juga.</p>
  <form method="get" class="toolbar" style="margin:0 0 8px">
    <select name="outlet" onchange="this.form.submit()" aria-label="Outlet">
      @foreach ($outlets as $o)<option value="{{ $o->id }}" @selected($o->id === $outlet?->id)>{{ $o->name }}</option>@endforeach
    </select>
  </form>
  @forelse ($unscheduled as $u)
    <form method="post" action="{{ route('karyawan.attendance.store') }}" class="attendance-form" style="margin-bottom:8px">
      @csrf
      <input type="hidden" name="shift_key" value="{{ $u['shift']->id }}|{{ $u['date'] }}">
      <input type="hidden" name="type" value="check_in">
      <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy">
      <button class="btn btn-outline btn-block" type="submit" disabled data-label="Absen masuk {{ $u['shift']->label }} ({{ $time($u['starts_at']) }}–{{ $time($u['ends_at']) }})">Menunggu lokasi HP…</button>
    </form>
  @empty
    <p class="small muted">Belum ada shift {{ $outlet?->name }} yang bisa diabsen sekarang.</p>
  @endforelse
</details>

@if ($history->isNotEmpty())
  <div class="card">
    <h3>Riwayat absen</h3>
    <table class="data-table">
      <thead><tr><th>Waktu</th><th>Shift</th><th>Status</th></tr></thead>
      <tbody>
        @foreach ($history as $h)
          <tr>
            <td>{{ $h->recorded_at->translatedFormat('D, d M H:i') }}<br><span class="small muted">{{ $h->type->label() }}</span></td>
            <td>{{ $h->outlet->name }} · {{ $h->outletShift->label }}</td>
            <td>
              @if ($h->timingLabel())<span class="badge badge-warn">{{ $h->timingLabel() }}</span>@endif
              @include('karyawan.partials.attendance-review', ['attendance' => $h])
              @if (! $h->isCancelled() && ! $h->timingLabel() && ! $h->is_flagged && ! $h->review_status && ! $h->isCorrected())<span class="badge">Tepat waktu</span>@endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@endif

<script>
  (function () {
    // Tombol absen baru aktif setelah lokasi HP terbaca (atau gagal dibaca), agar absen tidak terkirim tanpa lokasi.
    // Bila lokasi tidak diizinkan, absen tetap bisa dikirim tetapi ditinjau admin.
    const status = document.getElementById('loc-status');
    const ready = () => document.querySelectorAll('.attendance-form button[data-label]').forEach(b => {
      b.disabled = false; b.textContent = b.dataset.label;
    });
    const fill = (lat, lng, acc) => document.querySelectorAll('.attendance-form').forEach(f => {
      f.elements.latitude.value = lat; f.elements.longitude.value = lng; f.elements.accuracy.value = acc;
    });
    if (!navigator.geolocation) {
      status.textContent = 'HP tidak mendukung lokasi — absen akan ditinjau admin.';
      ready();
      return;
    }
    navigator.geolocation.getCurrentPosition(pos => {
      fill(pos.coords.latitude, pos.coords.longitude, pos.coords.accuracy);
      status.textContent = 'Lokasi HP terbaca (±' + Math.round(pos.coords.accuracy) + ' m).'
        + (pos.coords.accuracy > {{ (int) config('absensi.max_accuracy_m') }} ? ' Akurasi rendah — coba di luar ruangan / nyalakan GPS lalu muat ulang.' : '');
      ready();
    }, () => {
      status.textContent = 'Lokasi tidak diizinkan — absen tetap bisa dikirim, tetapi akan ditinjau admin. Izinkan lokasi di browser agar langsung tercatat.';
      ready();
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
  })();
</script>
@endsection

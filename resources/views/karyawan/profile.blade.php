@extends('layouts.karyawan')

@section('title', 'Profil')
@section('container-class', 'narrow')

@section('content')
<h1>Profil</h1>

<div class="card">
  <h3>Data diri</h3>
  <p class="muted small">Kode karyawan: <strong>{{ $employee->code }}</strong> (tidak bisa diubah)</p>
  @php($stockOutlets = $employee->stockOutlets()->pluck('outlets.name'))
  @if ($employee->is_pic || $stockOutlets->isNotEmpty())
    <p class="small">Peran:
      @if ($employee->is_pic)<span class="badge">PIC outlet</span>@endif
      @foreach ($stockOutlets as $name)<span class="badge badge-warn">Penanggung jawab stok · {{ $name }}</span> @endforeach
    </p>
  @endif
  <form method="post" action="{{ route('karyawan.profile.update') }}">
    @csrf @method('PUT')
    <label for="name">Nama lengkap</label>
    <input id="name" name="name" value="{{ old('name', $employee->name) }}" required>
    @error('name') <p class="err">{{ $message }}</p> @enderror

    <div class="form-row">
      <div>
        <label for="birth_place">Tempat lahir</label>
        <input id="birth_place" name="birth_place" value="{{ old('birth_place', $employee->birth_place) }}">
      </div>
      <div>
        <label for="birth_date">Tanggal lahir</label>
        <input id="birth_date" type="date" name="birth_date" value="{{ old('birth_date', $employee->birth_date?->toDateString()) }}">
        @error('birth_date') <p class="err">{{ $message }}</p> @enderror
      </div>
    </div>

    <label for="domicile">Domisili (kecamatan / kota)</label>
    <input id="domicile" name="domicile" value="{{ old('domicile', $employee->domicile) }}" placeholder="mis. Sukolilo, Surabaya">

    <div class="form-row">
      <div>
        <label for="phone">No. HP</label>
        <input id="phone" name="phone" inputmode="tel" value="{{ old('phone', $employee->phone) }}" placeholder="08xxxxxxxxxx">
        @error('phone') <p class="err">{{ $message }}</p> @enderror
      </div>
      <div>
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email', $employee->email) }}">
        @error('email') <p class="err">{{ $message }}</p> @enderror
      </div>
    </div>

    <div class="form-row">
      <div>
        <label for="latitude">Latitude rumah (opsional)</label>
        <input id="latitude" name="latitude" inputmode="decimal" value="{{ old('latitude', $employee->latitude) }}" placeholder="-7.2812">
      </div>
      <div>
        <label for="longitude">Longitude rumah (opsional)</label>
        <input id="longitude" name="longitude" inputmode="decimal" value="{{ old('longitude', $employee->longitude) }}" placeholder="112.7950">
      </div>
    </div>
    @error('latitude') <p class="err">{{ $message }}</p> @enderror
    <p class="muted small">
      Koordinat dipakai menghitung jarak domisili ke outlet.
      <button type="button" class="btn btn-outline btn-sm" id="use-location">Pakai lokasi saya sekarang</button>
    </p>

    <button class="btn" type="submit">Simpan data diri</button>
  </form>
</div>

<div class="card">
  <h3>Ganti PIN</h3>
  <p class="muted small">PIN baru aktif setelah disetujui admin. Minimal 6 digit, bukan angka berurutan/berulang.</p>
  @php($pending = $pinRequests->firstWhere('status', \App\Enums\PinRequestStatus::Pending))
  @if ($pending)
    <div class="flash flash-info">Pengajuan PIN baru menunggu approval admin (diajukan {{ $pending->created_at->translatedFormat('d M Y H:i') }}).</div>
  @else
    <form method="post" action="{{ route('karyawan.profile.pin') }}" autocomplete="off">
      @csrf
      <label for="new_pin">PIN baru</label>
      <input id="new_pin" type="password" name="new_pin" inputmode="numeric" required autocomplete="new-password">
      <label for="new_pin_confirmation">Konfirmasi PIN baru</label>
      <input id="new_pin_confirmation" type="password" name="new_pin_confirmation" inputmode="numeric" required autocomplete="new-password">
      @error('new_pin') <p class="err">{{ $message }}</p> @enderror
      <button class="btn btn-block" type="submit">Ajukan ganti PIN</button>
    </form>
  @endif

  @if ($pinRequests->isNotEmpty())
    <h3 style="margin-top:18px">Riwayat pengajuan</h3>
    <table class="data-table">
      <thead><tr><th>Diajukan</th><th>Status</th><th>Diputuskan</th></tr></thead>
      <tbody>
        @foreach ($pinRequests as $r)
          <tr>
            <td>{{ $r->created_at->translatedFormat('d M Y H:i') }}</td>
            <td>{{ $r->status->label() }}</td>
            <td>{{ $r->decided_at?->translatedFormat('d M Y H:i') ?? '-' }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</div>

<script>
  document.getElementById('use-location').addEventListener('click', () => {
    if (!navigator.geolocation) { alert('Browser tidak mendukung lokasi.'); return; }
    navigator.geolocation.getCurrentPosition(
      (p) => {
        document.getElementById('latitude').value = p.coords.latitude.toFixed(7);
        document.getElementById('longitude').value = p.coords.longitude.toFixed(7);
      },
      () => alert('Gagal mengambil lokasi. Pastikan izin lokasi diberikan.'),
      { enableHighAccuracy: true, timeout: 10000 },
    );
  });
</script>
@endsection

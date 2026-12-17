@extends('layouts.karyawan')

@section('title', 'Absensi')
@section('container-class', 'narrow')

@section('content')
@php($time = fn ($t) => $t->format('H:i'))
<h1>Absensi</h1>

@foreach (['type', 'shift_key', 'latitude', 'photo', 'attendance', 'overtime_ordered_by', 'overtime_reason'] as $key)
  @error($key) <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror
@endforeach

<p class="small muted" id="loc-status" role="status">Mengambil lokasi HP… (wajib, dipakai untuk mencatat jarak kamu ke outlet)</p>
<button type="button" class="btn btn-outline btn-block" id="loc-retry" hidden style="margin-bottom:12px">Coba ambil lokasi lagi</button>
@if ($photoRequired)
  <p class="small muted">Saat menekan tombol absen, kamera depan terbuka untuk foto selfie sebagai bukti kehadiran. Foto hanya bisa dilihat admin dan dihapus otomatis setelah {{ config('absensi.photo_retention_days') }} hari.</p>
@endif

@if ($activeCheckInMessage)
  <div class="flash flash-error" role="status">{{ $activeCheckInMessage }}</div>
@endif

@if ($shifts === [])
  <div class="card center">
    <strong>Kamu tidak punya jadwal shift hari ini.</strong>
    <p class="small muted">Bila kamu tetap masuk (mis. menggantikan teman), pilih shift di bagian <strong>Tidak ada di jadwal?</strong> di bawah. Cek juga <a href="{{ route('karyawan.schedule') }}">Jadwal Saya</a>.</p>
  </div>
@endif

@foreach ($shifts as $s)
  @php($key = $s['shift']->id.'|'.$s['date'])
  <div class="card">
    @php($badge = ['check_in' => ['badge-ok', 'Bisa absen masuk'], 'check_out' => ['badge-ok', 'Bisa absen pulang'], 'upcoming' => ['badge-muted', 'Belum dibuka'], 'done' => ['badge-muted', '✓ Selesai'], 'missed' => ['badge-danger', 'Terlewat'], 'blocked' => ['badge-warn', 'Belum bisa absen']][$s['status']])
    <p class="shift-status"><span class="badge {{ $badge[0] }}">{{ $badge[1] }}</span></p>
    <h3 style="margin-bottom:4px">{{ $s['shift']->label }} · {{ $s['outlet']->name }}</h3>
    <p class="small muted" style="margin-top:0">
      {{ \Illuminate\Support\Carbon::parse($s['date'])->translatedFormat('l, d M') }} · {{ $time($s['starts_at']) }}–{{ $time($s['ends_at']) }}
      @unless ($s['slot'])<span class="badge badge-warn">tanpa jadwal · ditinjau admin</span>@endunless
    </p>

    <table class="data-table">
      <tbody>
        @foreach ($needsCheckOut ? ['check_in' => 'Masuk', 'check_out' => 'Pulang'] : ['check_in' => 'Masuk'] as $field => $label)
          @php($rec = $s[$field])
          <tr>
            <td>{{ $label }}</td>
            <td>
              @if ($rec)
                <strong>{{ $time($rec->recorded_at) }}</strong>
                @if ($rec->timingLabel())<span class="badge badge-warn">{{ $rec->timingLabel() }}</span>@endif
                @include('karyawan.partials.attendance-review', ['attendance' => $rec])
                @include('karyawan.partials.overtime-status', ['attendance' => $rec])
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
      <form method="post" action="{{ route('karyawan.attendance.store') }}" enctype="multipart/form-data" class="attendance-form" style="margin-top:12px">
        @csrf
        <input type="hidden" name="shift_key" value="{{ $key }}">
        <input type="hidden" name="type" value="{{ $s['can_check_in'] ? 'check_in' : 'check_out' }}">
        <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy"><input type="file" name="photo" accept="image/*" capture="user" class="photo-input" hidden>
        @if ($s['can_check_out'] && $overtimeOrderers !== [])
          {{-- Lembur dadakan di lokasi: wajib pilih siapa yang menyuruh + alasan, lalu ditinjau owner. --}}
          @php($old = old('shift_key') === $key)
          <label style="display:flex; gap:8px; align-items:flex-start; font-weight:normal; margin-bottom:8px">
            <input type="checkbox" name="overtime" value="1" class="overtime-toggle" style="width:auto; margin-top:3px" @checked($old && old('overtime'))>
            Saya lembur (disuruh owner/manajer di lokasi)
          </label>
          <div class="overtime-fields" @unless ($old && old('overtime')) hidden @endunless>
            <label for="ot-by-{{ $loop->index }}">Yang menyuruh lembur</label>
            <select id="ot-by-{{ $loop->index }}" name="overtime_ordered_by">
              <option value="">Pilih owner/manajer</option>
              @foreach ($overtimeOrderers as $id => $name)
                <option value="{{ $id }}" @selected($old && (int) old('overtime_ordered_by') === $id)>{{ $name }}</option>
              @endforeach
            </select>
            <label for="ot-reason-{{ $loop->index }}">Alasan lembur</label>
            <textarea id="ot-reason-{{ $loop->index }}" name="overtime_reason" rows="3" minlength="10" maxlength="500" style="width:100%; padding:11px 12px; font:inherit; border:1.5px solid var(--line); border-radius:10px; box-sizing:border-box" placeholder="mis. ramai pengunjung, diminta bantu closing bar">{{ $old ? old('overtime_reason') : '' }}</textarea>
            <p class="small muted" style="margin:4px 0 10px">Lembur dihitung dari jam selesai shift ({{ $time($s['ends_at']) }}) sampai kamu absen pulang, lalu ditinjau owner. Foto pulang tetap wajib.</p>
          </div>
        @endif
        <button class="btn btn-block" type="submit" disabled data-label="{{ $s['can_check_in'] ? 'Absen masuk' : 'Absen pulang' }}">Menunggu lokasi HP…</button>
      </form>
    @endif
    @unless ($s['status'] === 'blocked')
      <p class="small muted" style="margin-bottom:0">{{ $s['note'] }}</p>
    @endunless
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

<details class="card" @if ($shifts === []) open @endif>
  <summary><strong>Tidak ada di jadwal?</strong> <span class="small muted">(mis. menggantikan teman)</span></summary>
  <p class="small muted">Absen tetap tercatat, tetapi ditinjau admin. Bila kamu menggantikan teman, sebaiknya ajukan perubahan jadwal juga.</p>
  <form method="get" class="toolbar" style="margin:0 0 8px">
    <select name="outlet" onchange="this.form.submit()" aria-label="Outlet">
      @foreach ($outlets as $o)<option value="{{ $o->id }}" @selected($o->id === $outlet?->id)>{{ $o->name }}</option>@endforeach
    </select>
  </form>
  @forelse ($unscheduled as $u)
    @if ($u['can_check_in'])
      <form method="post" action="{{ route('karyawan.attendance.store') }}" enctype="multipart/form-data" class="attendance-form" style="margin-bottom:8px">
        @csrf
        <input type="hidden" name="shift_key" value="{{ $u['shift']->id }}|{{ $u['date'] }}">
        <input type="hidden" name="type" value="check_in">
        <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy"><input type="file" name="photo" accept="image/*" capture="user" class="photo-input" hidden>
        <button class="btn btn-outline btn-block" type="submit" disabled data-label="Absen masuk {{ $u['shift']->label }} ({{ $time($u['starts_at']) }}–{{ $time($u['ends_at']) }})">Menunggu lokasi HP…</button>
      </form>
    @else
      <p class="small" style="margin:0 0 8px">{{ $u['shift']->label }} ({{ $time($u['starts_at']) }}–{{ $time($u['ends_at']) }}) · <span class="muted">absen masuk {{ $u['note'] }}</span></p>
    @endif
  @empty
    <p class="small muted">Tidak ada shift lain di {{ $outlet?->name }} hari ini.</p>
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
              @include('karyawan.partials.overtime-status', ['attendance' => $h])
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
    // Lokasi HP wajib: tombol absen baru aktif setelah koordinat terbaca, agar jarak ke outlet selalu tercatat.
    // Gagal/timeout → coba ulang dengan akurasi biasa; tetap gagal → tombol terkunci + tombol "Coba lagi".
    const photoRequired = @json($photoRequired);
    const maxAccuracy = {{ (int) config('absensi.max_accuracy_m') }};
    const status = document.getElementById('loc-status');
    const retry = document.getElementById('loc-retry');
    const buttons = () => document.querySelectorAll('.attendance-form button[data-label]');
    const hasLocation = (f) => f.elements.latitude.value !== '' && f.elements.longitude.value !== '';
    const ready = () => buttons().forEach(b => {
      b.disabled = false;
      b.textContent = photoRequired ? 'Foto & ' + b.dataset.label.charAt(0).toLowerCase() + b.dataset.label.slice(1) : b.dataset.label;
    });
    const lock = (text) => buttons().forEach(b => { b.disabled = true; b.textContent = text; });
    const fill = (lat, lng, acc) => document.querySelectorAll('.attendance-form').forEach(f => {
      f.elements.latitude.value = lat; f.elements.longitude.value = lng; f.elements.accuracy.value = acc;
    });
    const failed = (err) => {
      fill('', '', '');
      lock('Lokasi belum terbaca');
      status.textContent = err && err.code === 1
        ? 'Akses lokasi ditolak. Izinkan lokasi untuk situs ini di pengaturan browser, nyalakan GPS, lalu tekan "Coba ambil lokasi lagi". Absen tidak bisa dikirim tanpa lokasi.'
        : 'Lokasi HP belum terbaca. Nyalakan GPS / pindah ke dekat pintu atau luar ruangan, lalu tekan "Coba ambil lokasi lagi". Absen tidak bisa dikirim tanpa lokasi.';
      retry.hidden = false;
    };
    const locate = () => {
      retry.hidden = true;
      lock('Menunggu lokasi HP…');
      status.textContent = 'Mengambil lokasi HP…';
      const ok = pos => {
        fill(pos.coords.latitude, pos.coords.longitude, pos.coords.accuracy);
        status.textContent = 'Lokasi HP terbaca (±' + Math.round(pos.coords.accuracy) + ' m).'
          + (pos.coords.accuracy > maxAccuracy ? ' Akurasi rendah — absen akan ditinjau admin. Coba di luar ruangan lalu tekan "Coba ambil lokasi lagi".' : '');
        retry.hidden = pos.coords.accuracy <= maxAccuracy;
        ready();
      };
      navigator.geolocation.getCurrentPosition(ok, err => {
        if (err.code === 1) { failed(err); return; }
        // Timeout / sinyal GPS lemah: coba sekali lagi tanpa akurasi tinggi (jaringan/wifi).
        status.textContent = 'GPS lambat, mencoba lagi…';
        navigator.geolocation.getCurrentPosition(ok, failed, { enableHighAccuracy: false, timeout: 20000, maximumAge: 120000 });
      }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 60000 });
    };
    retry.addEventListener('click', locate);

    // Foto selfie: diperkecil di HP (sisi terpanjang 1280 px, JPEG) supaya cepat terkirim dan hemat penyimpanan.
    const shrink = async (file) => {
      const max = 1280;
      const img = 'createImageBitmap' in window
        ? await createImageBitmap(file, { imageOrientation: 'from-image' })
        : await new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = no; i.src = URL.createObjectURL(file); });
      const scale = Math.min(1, max / Math.max(img.width, img.height));
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(img.width * scale); canvas.height = Math.round(img.height * scale);
      canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
      const blob = await new Promise(ok => canvas.toBlob(ok, 'image/jpeg', 0.75));
      return blob ? new File([blob], 'selfie.jpg', { type: 'image/jpeg' }) : file;
    };
    // "Saya lembur": tampilkan isian, dan wajibkan yang menyuruh + alasan hanya bila dicentang.
    document.querySelectorAll('.overtime-toggle').forEach(box => {
      const fields = box.closest('form').querySelector('.overtime-fields');
      const sync = () => {
        fields.hidden = !box.checked;
        fields.querySelectorAll('select, textarea').forEach(el => { el.required = box.checked; });
      };
      box.addEventListener('change', sync);
      sync();
    });
    document.querySelectorAll('.attendance-form').forEach(form => {
      const input = form.querySelector('.photo-input');
      const button = form.querySelector('button[type=submit]');
      form.addEventListener('submit', e => {
        if (!hasLocation(form)) { e.preventDefault(); failed(null); return; }
        if (photoRequired && input && !input.files.length) { e.preventDefault(); input.click(); return; }
        button.disabled = true; button.textContent = 'Mengirim…';
      });
      input?.addEventListener('change', async () => {
        if (!input.files.length) return;
        if (!hasLocation(form)) { input.value = ''; failed(null); return; }
        button.disabled = true; button.textContent = 'Menyiapkan foto…';
        try {
          const small = await shrink(input.files[0]);
          const dt = new DataTransfer(); dt.items.add(small); input.files = dt.files;
        } catch (err) { /* HP lama: kirim foto asli, server tetap membatasi ukurannya */ }
        button.textContent = 'Mengirim…';
        form.submit();
      });
    });

    if (!navigator.geolocation) {
      lock('Lokasi tidak didukung');
      status.textContent = 'Browser HP ini tidak mendukung lokasi, jadi absen tidak bisa dikirim. Buka lewat Chrome terbaru atau hubungi admin.';
      return;
    }
    locate();
    // Halaman dibuka lagi dari riwayat (tombol kembali): ambil ulang lokasi supaya tidak memakai posisi lama.
    window.addEventListener('pageshow', e => { if (e.persisted) locate(); });
  })();
</script>
@endsection

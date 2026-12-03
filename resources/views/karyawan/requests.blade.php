@extends('layouts.karyawan')

@section('title', 'Request Jadwal')

@section('content')
@php($months = \App\Support\IndonesianCalendar::MONTHS)
<div class="card">
  <h1>Request Jadwal</h1>
  @if ($employee->outlet)<p class="muted small" style="margin-top:-8px">Tim {{ $employee->outlet->name }}</p>@endif

  @if ($employee->is_fulltime)
    <div class="flash flash-info">
      Kamu <strong>karyawan fulltime</strong> di {{ $employee->outlet?->name ?? '-' }}: shift pagi &amp; sore di outletmu
      <strong>otomatis terisi setiap hari</strong>. Request di bawah hanya untuk kebutuhan khusus (mis. libur).
    </div>
  @endif

  <form method="get" class="toolbar">
    <select name="year" onchange="this.form.submit()" aria-label="Tahun">
      @foreach (range(now()->year - 1, now()->year + 1) as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach
    </select>
    <select name="month" onchange="this.form.submit()" aria-label="Bulan">
      @foreach ($months as $m => $label)<option value="{{ $m }}" @selected($m === $month)>{{ $label }}</option>@endforeach
    </select>
  </form>

  @if (! $requestPeriod)
    <div class="flash flash-info">Jendela request {{ $months[$month] }} {{ $year }} belum ditentukan admin.</div>
  @else
    <div class="flash {{ $hasEditable ? 'flash-ok' : 'flash-info' }}">
      Jendela request {{ $months[$month] }}: <strong>{{ $requestPeriod->statusLabel() }}</strong>
      ({{ $requestPeriod->opens_at->translatedFormat('d M H:i') }} – {{ $requestPeriod->closes_at->translatedFormat('d M H:i') }}).
      @unless ($hasEditable) Perubahan sekarang lewat <a href="#ajukan">Ajukan perubahan</a>. @endunless
    </div>
  @endif

  <form method="post" action="{{ route('karyawan.requests.update') }}" id="req-form">
    @csrf @method('PUT')
    <input type="hidden" name="year" value="{{ $year }}">
    <input type="hidden" name="month" value="{{ $month }}">
    @error('shifts') <p class="err" role="alert">{{ $message }}</p> @enderror
    @error('shifts.*') <p class="err" role="alert">{{ $message }}</p> @enderror

    <div class="scroll-x req-scroll">
      <table class="req-table">
        <thead>
          <tr>
            <th>Tgl</th><th>Hari</th>
            @foreach ($shifts as $shift)
              <th>{{ $shift->label }}<br><span class="muted small">{{ $shift->startsAt() }}–{{ $shift->endsAt() }}</span></th>
            @endforeach
            <th>Libur @if ($leaveQuota)<br><span class="muted small">terisi/kuota semua outlet</span>@endif</th><th></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($days as $d)
            <tr @class(['weekend' => $d['weekend']])>
              <td>{{ $d['day'] }}
                @if ($d['generated'])<br><span class="badge badge-warn">sdh digenerate</span>
                @elseif (! $d['editable'])<br><span class="badge">terkunci</span>@endif
              </td>
              <td>{{ $d['dayName'] }}</td>
              @foreach ($choices as $value)
                @php($isLeave = $value === \App\Models\ShiftRequest::LEAVE)
                @php($leaveFull = $isLeave && $leaveQuota && $d['selected'] !== $value && $d['leaveTaken'] >= $leaveQuota)
                <td>
                  @if ($d['editable'])
                    <input type="radio" name="shifts[{{ $d['date'] }}]" value="{{ $value }}" @checked($d['selected'] === $value) @disabled($leaveFull) aria-label="{{ $d['day'] }} {{ $value }}{{ $leaveFull ? ' (kuota penuh)' : '' }}">
                    @if ($isLeave && $leaveQuota)<br><span @class(['small', 'muted' => ! $leaveFull, 'err' => $leaveFull])>{{ $d['leaveTaken'] }}/{{ $leaveQuota }}</span>@endif
                  @else
                    {{ $d['selected'] === $value ? '●' : '' }}
                    @if ($d['selected'] === $value)<input type="hidden" name="shifts[{{ $d['date'] }}]" value="{{ $value }}">@endif
                  @endif
                </td>
              @endforeach
              <td>@if ($d['editable'])<button type="button" class="btn btn-outline btn-sm" data-clear="{{ $d['date'] }}" aria-label="Kosongkan tanggal {{ $d['day'] }}">✕</button>@endif</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    @if ($hasEditable)
      <p><button type="button" class="btn btn-outline btn-sm" data-clear-all>Kosongkan pilihan yang bisa diubah</button></p>
      <button type="submit" class="btn">Simpan Request</button>
    @endif
  </form>
</div>

<div class="card" id="ajukan">
  <h3>Ajukan perubahan jadwal</h3>
  <p class="muted small">Untuk tanggal yang terkunci (jendela request ditutup / jadwal sudah digenerate), termasuk libur dadakan.
    Jadwal baru berubah setelah disetujui admin. Tukar shift dengan teman tetap diatur lewat WhatsApp; pengajuan ini untuk memberi tahu admin.</p>
  <form method="post" action="{{ route('karyawan.changes.store') }}">
    @csrf
    <div class="form-row">
      <div>
        <label for="change-date">Tanggal</label>
        <input id="change-date" type="date" name="date" min="{{ today()->toDateString() }}" value="{{ old('date') }}" required>
        @error('date') <p class="err">{{ $message }}</p> @enderror
      </div>
      <div>
        <label for="change-shift">Menjadi</label>
        <select id="change-shift" name="requested_shift" required>
          @foreach ($choices as $value)<option value="{{ $value }}" @selected(old('requested_shift') === $value)>{{ ucfirst($value) }}</option>@endforeach
        </select>
      </div>
    </div>
    <label for="change-reason">Alasan</label>
    <input id="change-reason" name="reason" value="{{ old('reason') }}" maxlength="255" required placeholder="mis. ada ujian susulan">
    @error('reason') <p class="err">{{ $message }}</p> @enderror
    <button type="submit" class="btn btn-block">Kirim pengajuan</button>
  </form>

  @if ($changeRequests->isNotEmpty())
    <h3 style="margin-top:18px">Pengajuan {{ $months[$month] }}</h3>
    <table class="data-table">
      <thead><tr><th>Tanggal</th><th>Menjadi</th><th>Status</th><th></th></tr></thead>
      <tbody>
        @foreach ($changeRequests as $c)
          <tr>
            <td>{{ $c->date->translatedFormat('d M') }}</td>
            <td>{{ ucfirst($c->requested_shift) }}</td>
            <td>{{ $c->status->label() }}@if ($c->substitute) (pengganti {{ $c->substitute->code }})@endif
              @if ($c->decision_note)<br><span class="muted small">{{ $c->decision_note }}</span>@endif</td>
            <td>
              @if ($c->isPending())
                <form method="post" action="{{ route('karyawan.changes.destroy', $c) }}">@csrf @method('DELETE')
                  <button class="btn btn-outline btn-sm" type="submit">Batalkan</button></form>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</div>

<script>
  const form = document.getElementById('req-form');
  const clear = (date) => form.querySelectorAll(`input[type=radio][name="shifts[${date}]"]`).forEach(r => r.checked = false);
  form.querySelectorAll('[data-clear]').forEach(b => b.addEventListener('click', () => clear(b.dataset.clear)));
  form.querySelector('[data-clear-all]')?.addEventListener('click', () => form.querySelectorAll('input[type=radio]').forEach(r => r.checked = false));
  // Klik ulang radio yang sudah terpilih = batal pilih
  form.querySelectorAll('input[type=radio]').forEach(r => r.addEventListener('mousedown', function (e) {
    if (this.checked) { e.preventDefault(); this.checked = false; }
  }));
</script>
@endsection

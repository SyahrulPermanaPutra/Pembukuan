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

    @if ($multiple && $hasEditable)
      <p class="muted small">Centang <strong>semua shift yang kamu bisa</strong> di tiap tanggal (admin memilih salah satunya), atau Libur saja.</p>
      <details class="pattern-box">
        <summary><strong>Isi dari pola mingguan</strong> <span class="muted small">(lalu ubah tanggal tertentu bila perlu)</span></summary>
        <div class="scroll-x">
          <table class="req-table" id="pattern">
            <thead><tr><th>Hari</th>@foreach ($choices as $value)<th>{{ $value === \App\Models\ShiftRequest::LEAVE ? 'Libur' : $value }}</th>@endforeach</tr></thead>
            <tbody>
              @foreach (range(1, 7) as $dow)
                <tr data-pattern-dow="{{ $dow }}">
                  <td>{{ \App\Support\IndonesianCalendar::dayName($dow) }}</td>
                  @foreach ($choices as $value)
                    <td><input type="checkbox" value="{{ $value }}" @if ($value === \App\Models\ShiftRequest::LEAVE) data-leave @endif aria-label="{{ \App\Support\IndonesianCalendar::dayName($dow) }} {{ $value }}"></td>
                  @endforeach
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <p><button type="button" class="btn btn-outline btn-sm" data-apply-pattern>Terapkan ke semua tanggal yang bisa diubah</button></p>
      </details>
    @endif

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
            <tr @class(['weekend' => $d['weekend']]) data-dow="{{ $d['dow'] }}" data-date="{{ $d['date'] }}" @if ($d['editable']) data-editable @endif>
              <td>{{ $d['day'] }}
                @if ($d['generated'])<br><span class="badge badge-warn">sdh digenerate</span>
                @elseif (! $d['editable'])<br><span class="badge">terkunci</span>@endif
              </td>
              <td>{{ $d['dayName'] }}</td>
              @foreach ($choices as $value)
                @php($isLeave = $value === \App\Models\ShiftRequest::LEAVE)
                @php($isSelected = in_array($value, $d['selected'], true))
                @php($leaveFull = $isLeave && $leaveQuota && ! $isSelected && $d['leaveTaken'] >= $leaveQuota)
                <td>
                  @if ($d['editable'])
                    <input type="{{ $multiple ? 'checkbox' : 'radio' }}" name="shifts[{{ $d['date'] }}]{{ $multiple ? '[]' : '' }}" value="{{ $value }}" @checked($isSelected) @disabled($leaveFull) @if ($isLeave) data-leave @endif aria-label="{{ $d['day'] }} {{ $value }}{{ $leaveFull ? ' (kuota penuh)' : '' }}">
                    @if ($isLeave && $leaveQuota)<br><span @class(['small', 'muted' => ! $leaveFull, 'err' => $leaveFull])>{{ $d['leaveTaken'] }}/{{ $leaveQuota }}</span>@endif
                  @else
                    {{ $isSelected ? '●' : '' }}
                    @if ($isSelected)<input type="hidden" name="shifts[{{ $d['date'] }}]{{ $multiple ? '[]' : '' }}" value="{{ $value }}">@endif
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
  const inputs = (row) => row.querySelectorAll('input[type=radio], input[type=checkbox]');
  const clear = (date) => inputs(form.querySelector(`tr[data-date="${date}"]`)).forEach(r => r.checked = false);
  form.querySelectorAll('[data-clear]').forEach(b => b.addEventListener('click', () => clear(b.dataset.clear)));
  form.querySelector('[data-clear-all]')?.addEventListener('click', () => form.querySelectorAll('tr[data-editable]').forEach(row => inputs(row).forEach(r => r.checked = false)));
  // Beberapa shift: libur tidak bisa digabung dengan shift.
  form.querySelectorAll('tr[data-editable] input[type=checkbox], tr[data-pattern-dow] input[type=checkbox]').forEach(c => c.addEventListener('change', function () {
    if (!this.checked) return;
    this.closest('tr').querySelectorAll('input[type=checkbox]').forEach(o => {
      if (o !== this && (this.hasAttribute('data-leave') || o.hasAttribute('data-leave'))) o.checked = false;
    });
  }));
  // Pola mingguan → semua tanggal yang bisa diubah (pilihan yang terkunci, mis. kuota libur penuh, dilewati).
  form.querySelector('[data-apply-pattern]')?.addEventListener('click', () => {
    form.querySelectorAll('tr[data-editable]').forEach(row => {
      const pattern = form.querySelector(`tr[data-pattern-dow="${row.dataset.dow}"]`);
      const wanted = [...pattern.querySelectorAll('input:checked')].map(c => c.value);
      inputs(row).forEach(c => { if (!c.disabled) c.checked = wanted.includes(c.value); });
    });
  });
  // Klik ulang radio yang sudah terpilih = batal pilih
  form.querySelectorAll('input[type=radio]').forEach(r => r.addEventListener('mousedown', function (e) {
    if (this.checked) { e.preventDefault(); this.checked = false; }
  }));
</script>
@endsection

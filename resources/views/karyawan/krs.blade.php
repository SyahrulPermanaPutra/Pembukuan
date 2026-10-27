@extends('layouts.karyawan')

@section('title', 'KRS Kuliah')
@section('container-class', 'narrow')

@section('content')
<h1>Jadwal Kuliah (KRS)</h1>
<p class="muted">Sistem mempertimbangkan jadwal ini saat menempatkanmu ke shift, supaya tidak bentrok dengan jam kuliah.</p>

<div class="card">
  <h3>Tambah mata kuliah</h3>
  <form method="post" action="{{ route('karyawan.krs.store') }}">
    @csrf
    <label for="day_of_week">Hari</label>
    <select id="day_of_week" name="day_of_week" required>
      @foreach ($days as $value => $label)<option value="{{ $value }}" @selected(old('day_of_week') == $value)>{{ $label }}</option>@endforeach
    </select>
    <div class="form-row">
      <div>
        <label for="start_time">Jam mulai</label>
        <input id="start_time" type="time" name="start_time" value="{{ old('start_time') }}" required>
      </div>
      <div>
        <label for="end_time">Jam selesai</label>
        <input id="end_time" type="time" name="end_time" value="{{ old('end_time') }}" required>
      </div>
    </div>
    @error('end_time') <p class="err">{{ $message }}</p> @enderror
    <label for="course">Mata kuliah (opsional)</label>
    <input id="course" name="course" value="{{ old('course') }}" placeholder="mis. Pemrograman Web">
    <button class="btn btn-block" type="submit">Tambah</button>
  </form>
</div>

<div class="card">
  <h3>Daftar jadwal kuliah</h3>
  @if ($entries->isEmpty())
    <p class="muted">Belum ada jadwal kuliah yang diisi.</p>
  @else
    <table class="data-table">
      <thead><tr><th>Hari</th><th>Jam</th><th>Mata kuliah</th><th></th></tr></thead>
      <tbody>
        @foreach ($entries as $k)
          <tr>
            <td>{{ $k->dayName() }}</td>
            <td>{{ $k->startsAt() }}–{{ $k->endsAt() }}</td>
            <td>{{ $k->course ?: '—' }}</td>
            <td>
              <form method="post" action="{{ route('karyawan.krs.destroy', $k) }}" onsubmit="return confirm('Hapus jadwal kuliah ini?')">
                @csrf @method('DELETE')
                <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
              </form>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</div>
@endsection

@extends('layouts.karyawan')

@section('title', 'Jadwal Saya')

@section('content')
@php($months = \App\Support\IndonesianCalendar::MONTHS)
<div class="toolbar">
  <h1 style="margin:0 auto 0 0">Jadwal {{ $months[$month] }} {{ $year }}</h1>
  <form method="get" class="toolbar" style="margin:0">
    <select name="year" onchange="this.form.submit()" aria-label="Tahun">
      @foreach (range($year - 1, $year + 1) as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach
    </select>
    <select name="month" onchange="this.form.submit()" aria-label="Bulan">
      @foreach ($months as $m => $label)<option value="{{ $m }}" @selected($m === $month)>{{ $label }}</option>@endforeach
    </select>
  </form>
</div>

@if ($grid === null && $roster === null)
  <div class="card center muted">Jadwal {{ $months[$month] }} {{ $year }} belum dipublikasikan admin. Silakan cek lagi nanti.</div>
@else
  @if ($visibility->mode === \App\Enums\VisibilityMode::Range)
    <div class="flash flash-info">
      Jadwal yang sudah dipublikasikan: <strong>{{ $visibility->date_from?->translatedFormat('d M') }} s/d {{ $visibility->date_to?->translatedFormat('d M Y') }}</strong>.
    </div>
  @endif

  @if (! ($roster ?? $grid)['hasData'])
    <div class="card center muted">Belum ada jadwal untuk periode ini.</div>
  @elseif ($roster)
    <p class="small muted">Kode kamu: <strong>{{ $employee->code }}</strong> — baris kuning adalah jadwalmu.</p>
    <x-schedule-roster :roster="$roster" :mine="$employee->id" />
  @else
    <p class="small muted">Kode kamu: <strong>{{ $employee->code }}</strong> — sel kuning adalah jadwalmu.</p>
    <x-schedule-grid :grid="$grid" :mine="$employee->id" :notes="false" />
  @endif
@endif
@endsection

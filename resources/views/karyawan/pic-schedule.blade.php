@extends('layouts.karyawan')

@section('title', 'Jadwal Tim')

@section('content')
@php($months = \App\Support\IndonesianCalendar::MONTHS)
@php($query = fn (array $extra = []) => array_filter(['year' => $year, 'month' => $month, 'outlet_id' => $outletId] + $extra))
<h1>Jadwal Tim — {{ $months[$month] }} {{ $year }}</h1>

<form method="get" class="toolbar">
  <select name="year" aria-label="Tahun">
    @foreach (range($year - 1, $year + 1) as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach
  </select>
  <select name="month" aria-label="Bulan">
    @foreach ($months as $m => $label)<option value="{{ $m }}" @selected($m === $month)>{{ $label }}</option>@endforeach
  </select>
  <select name="outlet_id" aria-label="Outlet">
    <option value="">Semua outlet</option>
    @foreach ($outlets as $o)<option value="{{ $o->id }}" @selected($o->id === $outletId)>{{ $o->name }}</option>@endforeach
  </select>
  <input type="date" name="date_from" value="{{ $from }}" aria-label="Dari tanggal">
  <input type="date" name="date_to" value="{{ $to }}" aria-label="Sampai tanggal">
  <button class="btn btn-outline" type="submit">Tampilkan</button>
  <a class="btn" href="{{ route('karyawan.pic.export', $query(['date_from' => $from, 'date_to' => $to])) }}">Export CSV</a>
</form>

<div class="toolbar small">
  Cepat:
  <a class="btn btn-sm btn-outline" href="{{ route('karyawan.pic.schedule', $query()) }}">Seluruh bulan</a>
  @foreach ($presets as $p)
    <a class="btn btn-sm btn-outline" href="{{ route('karyawan.pic.schedule', $query(['date_from' => $p['from'], 'date_to' => $p['to']])) }}">{{ $p['label'] }}</a>
  @endforeach
</div>

<div class="flash flash-info">Mode <strong>lihat-saja</strong>. Untuk mengubah jadwal, hubungi admin.</div>

@if (! $grid['hasData'])
  <div class="card center muted">Belum ada jadwal untuk periode ini.</div>
@else
  <x-schedule-grid :grid="$grid" />
@endif
@endsection

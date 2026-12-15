@extends('layouts.karyawan')

@section('title', 'Beranda')
@section('container-class', 'narrow')

@section('content')
@php($time = fn ($t) => $t->format('H:i'))
<h1>Halo, {{ $employee->name }}</h1>
<p class="muted" style="margin-top:-8px">{{ now()->translatedFormat('l, d F Y') }}</p>

{{-- Shift hari ini: absen & rekap --}}
<div class="card">
  <h3>Shift hari ini</h3>
  @forelse ($shifts as $s)
    @php($absen = ['check_in' => ['badge-ok', 'Bisa absen masuk'], 'check_out' => ['badge-ok', 'Bisa absen pulang'], 'upcoming' => ['badge-muted', 'Absen belum dibuka'], 'done' => ['badge-muted', '✓ Absen selesai'], 'missed' => ['badge-danger', 'Absen terlewat'], 'blocked' => ['badge-warn', 'Belum bisa absen']][$s['status']])
    @php($recap = $recapStatus[$s['shift']->id.'|'.$s['date']] ?? null)
    <div class="today-shift" style="padding:10px 0;border-top:1px solid var(--line)">
      <strong>{{ $s['shift']->label }} · {{ $s['outlet']->name }}</strong>
      <span class="small muted">{{ $time($s['starts_at']) }}–{{ $time($s['ends_at']) }}</span>
      @unless ($s['slot'])<span class="badge badge-warn">tanpa jadwal</span>@endunless
      <p class="small" style="margin:6px 0 0">
        <span class="badge {{ $absen[0] }}">{{ $absen[1] }}</span>
        @if ($recap)
          @php($rekap = match ($recap['status']) {
              \App\Services\Kasir\RecapShiftResolver::RECAPPED => ['badge-muted', '✓ Sudah direkap'],
              \App\Services\Kasir\RecapShiftResolver::OPEN => ['badge-ok', 'Rekap bisa dikirim'],
              \App\Services\Kasir\RecapShiftResolver::LATE => ['badge-warn', 'Rekap susulan'],
              \App\Services\Kasir\RecapShiftResolver::UPCOMING => ['badge-muted', 'Rekap dibuka '.$time($recap['opens_at'])],
              default => ['badge-danger', 'Rekap lewat batas'],
          })
          <span class="badge {{ $rekap[0] }}">{{ $rekap[1] }}</span>
        @endif
      </p>
    </div>
  @empty
    <p class="muted">Tidak ada shift terjadwal hari ini.</p>
  @endforelse
  <div class="toolbar" style="margin-top:12px">
    <a class="btn" href="{{ route('karyawan.attendance.index') }}">Absensi</a>
    <a class="btn btn-outline" href="{{ route('karyawan.recap.create') }}">Rekap Pembukuan</a>
  </div>
</div>

{{-- Pengingat --}}
@if ($countDue->isNotEmpty() || $stationCountDue || $pendingChanges || $pendingPin || $nextPeriod?->isOpenAt(now()))
  <div class="card">
    <h3>Perlu perhatian</h3>
    <ul class="small" style="margin:0;padding-left:18px">
      @if ($stationCountDue)
        <li>Kamu shift CL: hitung sisa barang stasiun saat tutup. <a href="{{ route('karyawan.supply.count') }}">Hitung sisa →</a></li>
      @endif
      @foreach ($countDue as $outlet)
        <li>Opname stok <strong>{{ $outlet->name }}</strong> belum dilakukan. <a href="{{ route('karyawan.stock.count', ['outlet' => $outlet->id]) }}">Opname sekarang →</a></li>
      @endforeach
      @if ($nextPeriod?->isOpenAt(now()))
        <li>Request jadwal <strong>{{ $nextMonth->translatedFormat('F Y') }}</strong> dibuka sampai {{ $nextPeriod->closes_at->translatedFormat('d M H:i') }}.
          <a href="{{ route('karyawan.requests', ['year' => $nextMonth->year, 'month' => $nextMonth->month]) }}">Isi request →</a></li>
      @endif
      @if ($pendingChanges)
        <li>{{ $pendingChanges }} pengajuan perubahan jadwal menunggu keputusan admin.</li>
      @endif
      @if ($pendingPin)
        <li>Pengajuan ganti PIN menunggu persetujuan admin.</li>
      @endif
    </ul>
  </div>
@endif

{{-- Jadwal 7 hari ke depan --}}
<div class="card">
  <h3>Jadwal 7 hari ke depan</h3>
  @if ($upcoming->isEmpty())
    <p class="muted small">Belum ada jadwal yang dipublikasikan untuk 7 hari ke depan.</p>
  @else
    <table class="data-table">
      <tbody>
        @foreach ($upcoming as $slot)
          <tr>
            <td>{{ $slot->date->translatedFormat('D, d M') }}</td>
            <td>{{ $slot->outletShift->label }} · {{ $slot->outletShift->outlet->name }}</td>
            @php([$from, $until] = $slot->window())
            <td class="small muted">{{ $from->format('H:i') }}–{{ $until->format('H:i') }}@if ($slot->hasOvertime()) ({{ $slot->displayCode() }})@endif</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
  <p class="small" style="margin-bottom:0"><a href="{{ route('karyawan.schedule') }}">Lihat jadwal sebulan →</a></p>
</div>
@endsection

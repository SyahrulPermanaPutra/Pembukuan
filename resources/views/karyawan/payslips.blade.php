@extends('layouts.karyawan')

@section('title', 'Slip Gaji')
@section('container-class', 'narrow')

@section('content')
@php
  $months = \App\Support\IndonesianCalendar::MONTHS;
  $rp = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.');
@endphp
<div class="toolbar">
  <h1 style="margin:0 auto 0 0">Gaji {{ $months[$month] }} {{ $year }}</h1>
  <form method="get" class="toolbar" style="margin:0">
    <select name="year" onchange="this.form.submit()" aria-label="Tahun">
      @foreach (range(now()->year - 1, max(now()->year, $year)) as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach
    </select>
    <select name="month" onchange="this.form.submit()" aria-label="Bulan">
      @foreach ($months as $m => $label)<option value="{{ $m }}" @selected($m === $month)>{{ $label }}</option>@endforeach
    </select>
  </form>
</div>
<p class="small muted">Periode {{ $from->translatedFormat('d M') }} – {{ $to->translatedFormat('d M Y') }}</p>

@if ($summary->isEmpty())
  <div class="card center muted">Belum ada shift tercatat di rekap pembukuan periode ini.</div>
@else
  <div class="card">
    <table class="data-table">
      <tbody>
        <tr><td>{{ $summary->monthly ? 'Gaji bulanan + shift tambahan' : 'Shift' }} ({{ $summary->rateLabel() }})@if ($summary->mealTotal() > 0)<br><small class="muted">termasuk uang makan/transport {{ $rp($summary->mealTotal()) }}</small>@endif</td><td style="text-align:right">{{ $rp($summary->shiftPay()) }}</td></tr>
        <tr><td>Bonus omset ({{ $summary->bonusShiftCount() }} shift capai target)</td><td style="text-align:right">{{ $rp($summary->bonusTotal()) }}</td></tr>
        @foreach ($summary->picLines as $line)
          <tr><td>{{ $line['label'] ?? 'Tunjangan PIC '.$line['outlet'] }}</td><td style="text-align:right">{{ $rp($line['amount']) }}</td></tr>
        @endforeach
        @foreach ($summary->adjustmentBonuses() as $line)
          <tr><td>{{ $line['note'] }}</td><td style="text-align:right">{{ $rp($line['amount']) }}</td></tr>
        @endforeach
        {{-- Mode "hanya informasi": catatan telat hanya untuk admin (Rekap Gaji), tidak tampil ke karyawan. --}}
        @if ($summary->lateDeducts && $summary->lateLines !== [])
          <tr><td>Potongan telat ({{ count($summary->lateLines) }}×)</td><td style="text-align:right">−{{ $rp($summary->lateTotal()) }}</td></tr>
        @endif
        @foreach ($summary->adjustmentDeductions() as $line)
          <tr><td>{{ $line['note'] }}</td><td style="text-align:right">−{{ $rp(-$line['amount']) }}</td></tr>
        @endforeach
        <tr><th>Total gaji</th><th style="text-align:right">{{ $rp($summary->total()) }}</th></tr>
      </tbody>
    </table>
    @if ($summary->isPaid())
      <p class="small"><span class="badge">Sudah dibayar</span> {{ $summary->paidAt->translatedFormat('d M Y') }}</p>
    @elseif (today()->between($from, $to))
      <p class="small muted">Periode berjalan — angka bertambah mengikuti rekap pembukuan.</p>
    @endif
    <p><a class="btn btn-outline btn-sm" href="{{ route('payslips.print', ['employee' => $summary->employee, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" target="_blank" rel="noopener">Lihat / cetak slip</a></p>
  </div>
@endif

@if ($payments->isNotEmpty())
  <div class="card">
    <h3>Gaji yang sudah dibayar</h3>
    <table class="data-table">
      <thead><tr><th>Periode</th><th>Shift</th><th style="text-align:right">Total</th><th></th></tr></thead>
      <tbody>
        @foreach ($payments as $p)
          <tr>
            <td>{{ $p->period_start->translatedFormat('d M') }} – {{ $p->period_end->translatedFormat('d M Y') }}</td>
            <td>{{ $p->shift_count }}</td>
            <td style="text-align:right">{{ $rp($p->total) }}</td>
            <td><a class="btn btn-outline btn-sm" href="{{ route('payslips.print', ['employee' => $summary->employee, 'from' => $p->period_start->toDateString(), 'to' => $p->period_end->toDateString()]) }}" target="_blank" rel="noopener">Slip</a></td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@endif
@endsection

@php
  $rp = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.');
  $e = $summary->employee;
  $periodLabel = \App\Services\Payroll\PayrollPeriod::label($from, $to);
  // Di HP kolom No/Nominal/Qty disembunyikan; rinciannya tampil sebagai baris kecil di bawah nama komponen.
  $calc = fn (int $nominal, int $qty) => '<small class="calc">'.e($rp($nominal)).' × '.$qty.'</small>';
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Slip Gaji {{ $e->code }} · {{ $periodLabel }}</title>
<link rel="icon" href="{{ asset('images/website/logo-mark.png') }}">
<style>
  * { box-sizing: border-box; }
  body { margin: 0; background: #EEF3EC; color: #1B2A21; font: 14px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
  .page { max-width: 760px; margin: 0 auto 24px; background: #fff; padding: 28px 32px; border-radius: 14px; border: 1px solid #C9D6CB; }
  .actions { max-width: 760px; margin: 0 auto; padding: 14px 0; display: flex; gap: 8px; justify-content: space-between; align-items: center; }
  .actions a { color: #1F5C3A; font-weight: 600; text-decoration: none; }
  .actions button { margin-left: auto; padding: 10px 18px; font: inherit; font-weight: 700; border-radius: 10px; border: 0; background: #1F5C3A; color: #fff; cursor: pointer; }

  .kop { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding-bottom: 16px; border-bottom: 3px solid #1F5C3A; }
  .brand { display: flex; align-items: center; gap: 12px; min-width: 0; }
  .brand img { width: 56px; height: auto; flex: none; }
  .brand strong { display: block; font-size: 1.25rem; color: #1F5C3A; }
  .brand span { display: block; color: #5B6B61; font-size: .85rem; }
  .doc { text-align: right; flex: none; }
  .doc strong { display: block; font-size: 1.1rem; letter-spacing: .08em; }
  .doc span { color: #5B6B61; font-size: .85rem; }

  .who { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 24px; margin: 16px 0 6px; }
  .who div { min-width: 0; }
  .who dt { color: #5B6B61; font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; }
  .who dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }

  h2 { font-size: .85rem; margin: 22px 0 6px; text-transform: uppercase; letter-spacing: .06em; color: #1F5C3A; }
  table.items { width: 100%; border-collapse: collapse; }
  table.items th, table.items td { border-bottom: 1px solid #E2E8E3; padding: 8px; text-align: left; vertical-align: top; }
  table.items th { background: #F3F7F4; font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; color: #5B6B61; }
  .num { text-align: right !important; font-variant-numeric: tabular-nums; white-space: nowrap; }
  table.items td small { color: #5B6B61; font-size: .8rem; font-weight: 400; }
  .calc, .sub { display: none; }
  .total td { font-weight: 700; border-bottom: 2px solid #1B2A21; }
  .net { margin-top: 18px; display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 14px 16px; background: #1F5C3A; color: #fff; border-radius: 10px; font-size: 1.15rem; font-weight: 700; }
  .sign { display: flex; justify-content: space-between; gap: 24px; margin-top: 40px; text-align: center; }
  .sign > div { flex: 0 1 220px; min-width: 0; }
  .sign .line { margin-top: 56px; border-top: 1px solid #1B2A21; padding-top: 4px; font-weight: 600; }
  .muted { color: #5B6B61; font-size: .85rem; text-align: center; margin-top: 20px; }

  @media (max-width: 560px) {
    body { font-size: 14px; }
    .actions { padding: 12px; }
    .page { padding: 18px 14px; border-radius: 0; border-left: 0; border-right: 0; }
    .brand img { width: 44px; }
    .brand strong { font-size: 1.1rem; }
    .doc strong { font-size: .95rem; }
    .hide-m { display: none; }
    .calc, .sub { display: block; }
    table.items th, table.items td { padding: 8px 4px; }
    .sign { gap: 12px; }
    .sign .line { margin-top: 44px; }
  }
  @media print {
    body { background: #fff; }
    .page { margin: 0; padding: 0; border: 0; }
    .actions { display: none; }
    .net { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
</style>
</head>
<body>
<div class="actions">
  @if (auth('employee')->check())<a href="{{ route('karyawan.payslips') }}">← Kembali</a>@endif
  <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
</div>
<div class="page">
  <div class="kop">
    <div class="brand">
      <img src="{{ asset('images/website/logo-mark.png') }}" alt="">
      <div><strong>{{ $company['name'] }}</strong><span>{{ $company['address'] }}, {{ $company['city'] }}</span></div>
    </div>
    <div class="doc"><strong>SLIP GAJI</strong><span>{{ $periodLabel }}</span></div>
  </div>

  <dl class="who">
    <div><dt>Nama</dt><dd>{{ $e->name }}</dd></div>
    <div><dt>NIP</dt><dd>{{ $e->employee_number ?? $e->code }}</dd></div>
    <div><dt>Jabatan</dt><dd>{{ $e->position ?? ($e->is_fulltime ? 'Karyawan Fulltime' : 'Karyawan Parttime') }}</dd></div>
    <div><dt>Email</dt><dd>{{ $e->email ?? '-' }}</dd></div>
  </dl>

  <h2>Pendapatan</h2>
  <table class="items">
    <thead><tr><th class="hide-m">No</th><th>Komponen</th><th class="num hide-m">Nominal</th><th class="num hide-m">Qty</th><th class="num">Total</th></tr></thead>
    <tbody>
      @php($no = 1)
      @php($meal = $summary->mealPerShift)
      @if ($summary->monthly)
        @php($m = $summary->monthly)
        <tr><td class="hide-m">{{ $no++ }}</td><td>Gaji bulanan<br><small>(masuk {{ $summary->shiftCount }} shift, minimal {{ $m['min_shifts'] }})</small></td><td class="num hide-m">{{ $rp($m['salary']) }}</td><td class="num hide-m">1</td><td class="num">{{ $rp($m['salary']) }}</td></tr>
        @if ($m['extra_shifts'] > 0)
          <tr><td class="hide-m">{{ $no++ }}</td><td>Gaji shift tambahan{!! $calc($m['extra_rate'] - $meal, $m['extra_shifts']) !!}</td><td class="num hide-m">{{ $rp($m['extra_rate'] - $meal) }}</td><td class="num hide-m">{{ $m['extra_shifts'] }}</td><td class="num">{{ $rp(($m['extra_rate'] - $meal) * $m['extra_shifts']) }}</td></tr>
        @endif
      @else
        @foreach ($summary->rateCounts as $rate => $count)
          <tr><td class="hide-m">{{ $no++ }}</td><td>Gaji shift{!! $calc($rate - $meal, $count) !!}</td><td class="num hide-m">{{ $rp($rate - $meal) }}</td><td class="num hide-m">{{ $count }}</td><td class="num">{{ $rp(($rate - $meal) * $count) }}</td></tr>
        @endforeach
      @endif
      @if ($meal > 0 && $summary->paidShiftCount() > 0)
        <tr><td class="hide-m">{{ $no++ }}</td><td>Uang makan/transport{!! $calc($meal, $summary->paidShiftCount()) !!}</td><td class="num hide-m">{{ $rp($meal) }}</td><td class="num hide-m">{{ $summary->paidShiftCount() }}</td><td class="num">{{ $rp($summary->mealTotal()) }}</td></tr>
      @endif
      <tr><td class="hide-m">{{ $no++ }}</td><td>Bonus omset<br><small>({{ $summary->bonusShiftCount() }} shift capai target)</small></td><td class="num hide-m">—</td><td class="num hide-m">{{ $summary->bonusShiftCount() }}</td><td class="num">{{ $rp($summary->bonusTotal()) }}</td></tr>
      @foreach ($summary->picLines as $line)
        @php($perPeriod = intdiv($line['amount'], max($line['periods'], 1)))
        <tr><td class="hide-m">{{ $no++ }}</td><td>{{ $line['label'] ?? 'Tunjangan PIC '.$line['outlet'] }}{!! $calc($perPeriod, $line['periods']) !!}</td><td class="num hide-m">{{ $rp($perPeriod) }}</td><td class="num hide-m">{{ $line['periods'] }}</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
      @endforeach
      @foreach ($summary->overtimeLines as $line)
        <tr><td class="hide-m">{{ $no++ }}</td><td>Lembur {{ \Illuminate\Support\Carbon::parse($line['date'])->translatedFormat('d M') }}<br><small>({{ $line['shift'] }} {{ $line['outlet'] }})</small></td><td class="num hide-m">—</td><td class="num hide-m">{{ \App\Models\OvertimeRequest::duration($line['minutes']) }}</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
      @endforeach
      @foreach ($summary->adjustmentBonuses() as $line)
        <tr><td class="hide-m">{{ $no++ }}</td><td>{{ $line['note'] }}</td><td class="num hide-m">{{ $rp($line['amount']) }}</td><td class="num hide-m">1</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
      @endforeach
      <tr class="total"><td class="hide-m"></td><td>Total pendapatan</td><td class="hide-m"></td><td class="hide-m"></td><td class="num">{{ $rp($summary->earnings()) }}</td></tr>
    </tbody>
  </table>

  @if ($summary->deductions() > 0)
    <h2>Potongan</h2>
    <table class="items">
      <thead><tr><th class="hide-m">No</th><th>Komponen</th><th class="num hide-m">Qty</th><th class="num">Total</th></tr></thead>
      <tbody>
        @php($no = 1)
        @if ($summary->lateDeducts && $summary->lateLines !== [])
          <tr><td class="hide-m">{{ $no++ }}</td><td>Telat<small class="sub">{{ count($summary->lateLines) }}×</small></td><td class="num hide-m">{{ count($summary->lateLines) }}</td><td class="num">{{ $rp($summary->lateTotal()) }}</td></tr>
        @endif
        @foreach ($summary->adjustmentDeductions() as $line)
          <tr><td class="hide-m">{{ $no++ }}</td><td>{{ $line['note'] }}</td><td class="num hide-m">1</td><td class="num">{{ $rp(-$line['amount']) }}</td></tr>
        @endforeach
        <tr class="total"><td class="hide-m"></td><td>Total potongan</td><td class="hide-m"></td><td class="num">{{ $rp($summary->deductions()) }}</td></tr>
      </tbody>
    </table>
  @endif

  <div class="net"><span>Total Gaji</span><span>{{ $rp($summary->total()) }}</span></div>

  @if ($summary->bonusLines !== [])
    <h2>Rincian bonus</h2>
    <table class="items">
      <thead><tr><th>Tanggal</th><th class="hide-m">Outlet</th><th class="hide-m">Shift</th><th class="num">Omset bersih</th><th class="num">Bonus</th></tr></thead>
      <tbody>
        @foreach ($summary->bonusLines as $line)
          <tr><td>{{ \Illuminate\Support\Carbon::parse($line['date'])->translatedFormat('d M') }}<small class="sub">{{ $line['outlet'] }} · {{ $line['shift'] }}</small></td><td class="hide-m">{{ $line['outlet'] }}</td><td class="hide-m">{{ $line['shift'] }}</td><td class="num">{{ $rp($line['sales']) }}@if (($line['minus'] ?? 0) > 0)<br><small>minus {{ $rp($line['minus']) }}</small>@endif</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
        @endforeach
      </tbody>
    </table>
  @endif

  {{-- Gaji lama yang dibayar saat mode "hanya informasi": rincian telat tidak tampil di slip. --}}
  @if ($summary->lateDeducts && $summary->lateLines !== [])
    <h2>Rincian telat</h2>
    <table class="items">
      <thead><tr><th>Tanggal</th><th class="hide-m">Outlet</th><th class="hide-m">Shift</th><th class="num">Telat</th><th class="num">Potongan</th></tr></thead>
      <tbody>
        @foreach ($summary->lateLines as $line)
          <tr><td>{{ \Illuminate\Support\Carbon::parse($line['date'])->translatedFormat('d M') }}<small class="sub">{{ $line['outlet'] }} · {{ $line['shift'] }}</small></td><td class="hide-m">{{ $line['outlet'] }}</td><td class="hide-m">{{ $line['shift'] }}</td><td class="num">{{ $line['minutes'] === null ? '—' : $line['minutes'].' menit' }}@if (! empty($line['corrected']))<br><small>dikoreksi admin</small>@endif</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
        @endforeach
      </tbody>
    </table>
  @endif

  <div class="sign">
    <div>Penerima<div class="line">{{ $e->name }}</div></div>
    <div>{{ $company['city'] }}, {{ $to->translatedFormat('d M Y') }}<div class="line">{{ $company['signer'] }}</div></div>
  </div>
  @if ($summary->isPaid())
    <p class="muted">Dibayar {{ $summary->paidAt->translatedFormat('d M Y') }}</p>
  @elseif ($to->isFuture())
    <p class="muted">Periode belum selesai — angka masih bisa bertambah.</p>
  @endif
</div>
</body>
</html>

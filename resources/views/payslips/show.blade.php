@php
  $rp = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.');
  $e = $summary->employee;
  $periodLabel = $from->translatedFormat('d M').' – '.$to->translatedFormat('d M Y');
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Slip Gaji {{ $e->code }} · {{ $periodLabel }}</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; background: #eef0f2; color: #111; font: 14px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
  .page { max-width: 760px; margin: 24px auto; background: #fff; padding: 32px 36px; border-radius: 8px; }
  .head { display: flex; justify-content: space-between; gap: 24px; margin-bottom: 20px; }
  .head table td { padding: 1px 8px 1px 0; vertical-align: top; }
  .company { text-align: right; }
  .company strong { font-size: 1.1rem; }
  h2 { font-size: .95rem; margin: 18px 0 6px; text-transform: uppercase; letter-spacing: .04em; }
  table.items { width: 100%; border-collapse: collapse; }
  table.items th, table.items td { border-bottom: 1px solid #ddd; padding: 6px 8px; text-align: left; }
  table.items th { background: #f4f6f8; font-size: .8rem; text-transform: uppercase; }
  .num { text-align: right !important; font-variant-numeric: tabular-nums; white-space: nowrap; }
  .total td { font-weight: 700; border-bottom: 2px solid #111; }
  .net { margin-top: 18px; display: flex; justify-content: space-between; padding: 12px 14px; background: #f0f8f3; border: 1px solid #b7dcc5; border-radius: 6px; font-size: 1.1rem; font-weight: 700; }
  .sign { display: flex; justify-content: space-between; margin-top: 40px; text-align: center; }
  .sign div { min-width: 200px; }
  .sign .line { margin-top: 56px; border-top: 1px solid #111; padding-top: 4px; }
  .muted { color: #666; font-size: .85rem; }
  .actions { text-align: center; margin: 16px; }
  .actions button { padding: 10px 18px; font: inherit; border-radius: 8px; border: 1px solid #1F5C3A; background: #1F5C3A; color: #fff; cursor: pointer; }
  @media print { body { background: #fff; } .page { margin: 0; padding: 0; } .actions { display: none; } }
</style>
</head>
<body>
<div class="actions"><button type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>
<div class="page">
  <div class="head">
    <table>
      <tr><td>NIP</td><td>: {{ $e->employee_number ?? $e->code }}</td></tr>
      <tr><td>Nama</td><td>: {{ $e->name }}</td></tr>
      <tr><td>Jabatan</td><td>: {{ $e->position ?? ($e->is_fulltime ? 'Karyawan Fulltime' : 'Karyawan Parttime') }}</td></tr>
      <tr><td>Email</td><td>: {{ $e->email ?? '-' }}</td></tr>
      <tr><td>Periode</td><td>: {{ $periodLabel }}</td></tr>
    </table>
    <div class="company">
      <strong>{{ $company['name'] }}</strong><br>{{ $company['address'] }}<br>{{ $company['city'] }}
    </div>
  </div>

  <h2>Pendapatan</h2>
  <table class="items">
    <thead><tr><th>No</th><th>Komponen</th><th class="num">Nominal</th><th class="num">Qty</th><th class="num">Total</th></tr></thead>
    <tbody>
      @php($no = 1)
      @php($meal = $summary->mealPerShift)
      @if ($summary->monthly)
        @php($m = $summary->monthly)
        <tr><td>{{ $no++ }}</td><td>Gaji bulanan <small>(masuk {{ $summary->shiftCount }} shift, minimal {{ $m['min_shifts'] }})</small></td><td class="num">{{ $rp($m['salary']) }}</td><td class="num">1</td><td class="num">{{ $rp($m['salary']) }}</td></tr>
        @if ($m['extra_shifts'] > 0)
          <tr><td>{{ $no++ }}</td><td>Gaji shift tambahan</td><td class="num">{{ $rp($m['extra_rate'] - $meal) }}</td><td class="num">{{ $m['extra_shifts'] }}</td><td class="num">{{ $rp(($m['extra_rate'] - $meal) * $m['extra_shifts']) }}</td></tr>
        @endif
      @else
        @foreach ($summary->rateCounts as $rate => $count)
          <tr><td>{{ $no++ }}</td><td>Gaji shift</td><td class="num">{{ $rp($rate - $meal) }}</td><td class="num">{{ $count }}</td><td class="num">{{ $rp(($rate - $meal) * $count) }}</td></tr>
        @endforeach
      @endif
      @if ($meal > 0 && $summary->paidShiftCount() > 0)
        <tr><td>{{ $no++ }}</td><td>Uang makan/transport</td><td class="num">{{ $rp($meal) }}</td><td class="num">{{ $summary->paidShiftCount() }}</td><td class="num">{{ $rp($summary->mealTotal()) }}</td></tr>
      @endif
      <tr><td>{{ $no++ }}</td><td>Bonus omset ({{ $summary->bonusShiftCount() }} shift capai target)</td><td class="num">—</td><td class="num">{{ $summary->bonusShiftCount() }}</td><td class="num">{{ $rp($summary->bonusTotal()) }}</td></tr>
      @foreach ($summary->picLines as $line)
        <tr><td>{{ $no++ }}</td><td>{{ $line['label'] ?? 'Tunjangan PIC '.$line['outlet'] }}</td><td class="num">{{ $rp(intdiv($line['amount'], max($line['periods'], 1))) }}</td><td class="num">{{ $line['periods'] }}</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
      @endforeach
      @foreach ($summary->adjustmentBonuses() as $line)
        <tr><td>{{ $no++ }}</td><td>{{ $line['note'] }}</td><td class="num">{{ $rp($line['amount']) }}</td><td class="num">1</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
      @endforeach
      <tr class="total"><td colspan="4">Total pendapatan</td><td class="num">{{ $rp($summary->earnings()) }}</td></tr>
    </tbody>
  </table>

  @if ($summary->deductions() > 0)
    <h2>Potongan</h2>
    <table class="items">
      <thead><tr><th>No</th><th>Komponen</th><th class="num">Qty</th><th class="num">Total</th></tr></thead>
      <tbody>
        @php($no = 1)
        @if ($summary->lateDeducts && $summary->lateLines !== [])
          <tr><td>{{ $no++ }}</td><td>Telat</td><td class="num">{{ count($summary->lateLines) }}</td><td class="num">{{ $rp($summary->lateTotal()) }}</td></tr>
        @endif
        @foreach ($summary->adjustmentDeductions() as $line)
          <tr><td>{{ $no++ }}</td><td>{{ $line['note'] }}</td><td class="num">1</td><td class="num">{{ $rp(-$line['amount']) }}</td></tr>
        @endforeach
        <tr class="total"><td colspan="3">Total potongan</td><td class="num">{{ $rp($summary->deductions()) }}</td></tr>
      </tbody>
    </table>
  @endif

  <div class="net"><span>Total Gaji</span><span>{{ $rp($summary->total()) }}</span></div>

  @if ($summary->bonusLines !== [])
    <h2>Rincian bonus</h2>
    <table class="items">
      <thead><tr><th>Tanggal</th><th>Outlet</th><th>Shift</th><th class="num">Omset bersih</th><th class="num">Bonus</th></tr></thead>
      <tbody>
        @foreach ($summary->bonusLines as $line)
          <tr><td>{{ \Illuminate\Support\Carbon::parse($line['date'])->translatedFormat('d M') }}</td><td>{{ $line['outlet'] }}</td><td>{{ $line['shift'] }}</td><td class="num">{{ $rp($line['sales']) }}@if (($line['minus'] ?? 0) > 0)<br><small>minus {{ $rp($line['minus']) }}</small>@endif</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
        @endforeach
      </tbody>
    </table>
  @endif

  {{-- Mode "hanya informasi": rincian telat hanya untuk admin (Rekap Gaji), tidak tampil di slip. --}}
  @if ($summary->lateDeducts && $summary->lateLines !== [])
    <h2>Rincian telat</h2>
    <table class="items">
      <thead><tr><th>Tanggal</th><th>Outlet</th><th>Shift</th><th class="num">Telat</th><th class="num">Potongan</th></tr></thead>
      <tbody>
        @foreach ($summary->lateLines as $line)
          <tr><td>{{ \Illuminate\Support\Carbon::parse($line['date'])->translatedFormat('d M') }}</td><td>{{ $line['outlet'] }}</td><td>{{ $line['shift'] }}</td><td class="num">{{ $line['minutes'] === null ? '—' : $line['minutes'].' menit' }}</td><td class="num">{{ $rp($line['amount']) }}</td></tr>
        @endforeach
      </tbody>
    </table>
  @endif

  <div class="sign">
    <div>Penerima<div class="line">{{ $e->name }}</div></div>
    <div>{{ $company['city'] }}, {{ $to->translatedFormat('d M Y') }}<div class="line">{{ $company['signer'] }}</div></div>
  </div>
  @if ($summary->isPaid())
    <p class="muted" style="text-align:center;margin-top:20px">Dibayar {{ $summary->paidAt->translatedFormat('d M Y') }}</p>
  @elseif ($to->isFuture())
    <p class="muted" style="text-align:center;margin-top:20px">Periode belum selesai — angka masih bisa bertambah.</p>
  @endif
</div>
</body>
</html>

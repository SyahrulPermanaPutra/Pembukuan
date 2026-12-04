@extends('layouts.karyawan')

@section('title', 'Rekap Degan')
@section('container-class', 'narrow')

@section('content')
@include('karyawan.stock.partials.nav', ['title' => 'Rekap Degan'])

<div class="card">
  <p class="small muted" style="margin-top:0">
    Sisa degan Putih (P) dan Ijo (I) semua outlet saat ini, dasar belanja degan besok.
    Butuh refill = sisa sudah di bawah atau sama dengan limit order outlet (stok minimum di Stok Terkini).
  </p>
  <pre id="degan-recap" style="white-space:pre-wrap; font-size:.85rem; background:var(--ok-bg); padding:12px; border-radius:10px; margin:0">{{ $text }}</pre>
  <div class="recap-actions" style="display:flex; gap:8px; margin-top:12px">
    <button type="button" class="btn" id="copy-degan-recap">Salin</button>
    <a class="btn btn-outline" href="https://wa.me/?text={{ rawurlencode($text) }}" target="_blank" rel="noopener">Kirim WA</a>
  </div>
</div>

<script>
  document.getElementById('copy-degan-recap').addEventListener('click', async function () {
    await navigator.clipboard.writeText(document.getElementById('degan-recap').textContent);
    this.textContent = 'Tersalin ✓';
  });
</script>
@endsection

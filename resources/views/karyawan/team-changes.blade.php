@extends('layouts.karyawan')

@section('title', 'Persetujuan Tim')

@section('content')
<h1>Pengajuan perubahan — tim saya</h1>
<p class="muted">Pengajuan anggota timmu yang menunggu keputusan. Pengganti diusulkan otomatis (free, tidak bentrok KRS, satu tim); admin bisa memilih pengganti lain dari panel.</p>

@if ($pending->isEmpty())
  <div class="card center muted">Tidak ada pengajuan yang menunggu.</div>
@else
  @foreach ($pending as $r)
    <div class="card">
      <h3>{{ $r->employee->code }} — {{ $r->date->translatedFormat('l, d M Y') }} → {{ ucfirst($r->requested_shift) }}</h3>
      <p class="small">Alasan: {{ $r->reason }}</p>
      <p class="small">Usulan pengganti: <strong>{{ $suggestions[$r->id]?->code ?? 'tidak ada (slot akan kosong)' }}</strong></p>
      <form method="post" action="{{ route('karyawan.pic.changes.decide', $r) }}" class="toolbar">
        @csrf
        <input name="note" placeholder="Catatan (opsional)" maxlength="255" aria-label="Catatan">
        <button class="btn" name="decision" value="approve" type="submit">Setujui</button>
        <button class="btn btn-danger" name="decision" value="reject" type="submit">Tolak</button>
      </form>
    </div>
  @endforeach
@endif
@endsection

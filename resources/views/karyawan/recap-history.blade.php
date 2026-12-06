@extends('layouts.karyawan')

@section('title', 'Riwayat Shift')
@section('container-class', 'narrow')

@section('content')
<h1>Riwayat Shift</h1>
<p class="small muted" style="margin-top:-6px">Shift dari rekap yang mencantumkan namamu sebagai petugas (dasar slip gaji). Rekap "Ditinjau admin" belum masuk gaji sampai disetujui admin. Ketuk salah satu untuk melihat rincian pembukuannya, misalnya untuk disalin ke buku.</p>

@if ($rows->isEmpty())
  <div class="card center muted">Belum ada shift yang tercatat atas namamu.</div>
@else
  <div class="card history-list">
    @foreach ($rows as $row)
      <a class="history-row" href="{{ route('karyawan.recap.show', $row->bookkeeping_entry_id) }}">
        <div>
          <strong>{{ $row->work_date->translatedFormat('D, d M Y') }}</strong>
          <span class="small muted">{{ $row->entry->outlet->name }} · {{ $row->entry->outletShift->label }} · dikirim {{ $row->entry->submitter?->code ?? 'admin' }}</span>
        </div>
        @if ($row->entry->is_flagged)<span class="badge badge-warn">Ditinjau admin</span>@else<span class="badge">Tercatat</span>@endif
        <span class="history-go" aria-hidden="true">›</span>
      </a>
    @endforeach
  </div>

  @if ($rows->hasPages())
    <nav class="pager" aria-label="Halaman riwayat">
      @if ($rows->previousPageUrl())<a class="btn btn-outline btn-sm" href="{{ $rows->previousPageUrl() }}">← Lebih baru</a>@else<span></span>@endif
      @if ($rows->nextPageUrl())<a class="btn btn-outline btn-sm" href="{{ $rows->nextPageUrl() }}">Lebih lama →</a>@endif
    </nav>
  @endif
@endif
@endsection

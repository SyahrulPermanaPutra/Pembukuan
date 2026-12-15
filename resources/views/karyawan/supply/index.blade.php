@extends('layouts.karyawan')

@section('title', 'Permintaan Saya')
@section('container-class', 'narrow')

@section('content')
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
<div class="toolbar">
  <h1 style="margin:0 auto 0 0">Permintaan Saya</h1>
  <a class="btn btn-sm" href="{{ route('karyawan.supply.create') }}">Minta barang</a>
</div>
@error('request') <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror

<div class="card">
  @forelse ($requests as $r)
    <div @if (! $loop->first) style="border-top:1px solid var(--line); padding-top:10px; margin-top:10px" @endif>
      <strong>{{ $r->created_at->translatedFormat('l, d M H:i') }}</strong>
      <span class="{{ $r->status->badge() }}">{{ $r->status->label() }}</span>
      <table class="data-table" style="margin-top:6px">
        <thead><tr><th>Barang</th><th class="num">Diminta</th><th class="num">Diberikan</th></tr></thead>
        <tbody>
          @foreach ($r->items as $line)
            <tr>
              <td>{{ $line->item->name }}</td>
              <td class="num">{{ $q($line->quantity_requested) }} {{ $line->item->unit }}</td>
              <td class="num">
                @if ($line->quantity_given === null)
                  <span class="muted">—</span>
                @else
                  <span @if ($line->quantity_given < $line->quantity_requested) style="color:var(--danger); font-weight:600" @endif>{{ $q($line->quantity_given) }}</span>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
      @if ($r->note)<div class="small muted">Catatan: {{ $r->note }}</div>@endif
      @if ($r->handed_at)
        <div class="small muted">Diserahkan {{ $r->handed_at->translatedFormat('d M H:i') }} oleh {{ $r->handler?->name ?? '—' }}</div>
      @endif
      @if ($r->isOpen())
        <form method="post" action="{{ route('karyawan.supply.cancel', $r) }}" onsubmit="return confirm('Batalkan permintaan ini?')" style="margin-top:6px">
          @csrf
          <button class="btn btn-danger btn-sm" type="submit">Batalkan</button>
        </form>
      @endif
    </div>
  @empty
    <p class="muted">Belum ada permintaan.</p>
  @endforelse
</div>
@if ($requests->hasPages())
  <nav class="pager" aria-label="Halaman permintaan">
    @if ($requests->previousPageUrl())<a class="btn btn-outline btn-sm" href="{{ $requests->previousPageUrl() }}">← Lebih baru</a>@else<span></span>@endif
    @if ($requests->nextPageUrl())<a class="btn btn-outline btn-sm" href="{{ $requests->nextPageUrl() }}">Lebih lama →</a>@endif
  </nav>
@endif
@endsection

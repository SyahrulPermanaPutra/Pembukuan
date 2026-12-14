@extends('layouts.karyawan')

@section('title', 'Stok')
@section('container-class', 'narrow')

@section('content')
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
@include('karyawan.stock.partials.nav', ['title' => 'Stok '.$outlet->shortName()])

@if ($isCountDay && ! $countedThisWeek)
  <div class="flash flash-info">Waktunya stok opname. <a href="{{ route('karyawan.stock.count') }}">Mulai hitung fisik</a>.</div>
@endif

@if ($incoming->isNotEmpty())
  <div class="card">
    <h3>Barang menunggu diterima</h3>
    @foreach ($incoming as $t)
      <div style="border-top:1px solid var(--line); padding:10px 0">
        <strong>Dari {{ $t->fromOutlet->name }}</strong>
        <span class="small muted">· {{ $t->sent_at->translatedFormat('d M H:i') }} oleh {{ $t->sender?->code ?? '—' }}</span>
        <ul class="small" style="margin:6px 0">
          @foreach ($t->items as $line)<li>{{ $line->item->name }}: {{ $q($line->quantity) }} {{ $line->item->unit }}</li>@endforeach
        </ul>
        @if ($t->note)<p class="small muted" style="margin:0 0 6px">{{ $t->note }}</p>@endif
        @if ($t->sent_by === $employee->id)
          <p class="small muted" style="margin:0">Kiriman kamu sendiri — penanggung jawab lain di outlet ini yang mengonfirmasi.</p>
        @else
          <form method="post" action="{{ route('karyawan.stock.transfers.receive', $t) }}" onsubmit="return confirm('Barang sudah diterima dan jumlahnya sesuai?')">
            @csrf
            <button class="btn btn-sm" type="submit">Konfirmasi diterima</button>
          </form>
        @endif
      </div>
    @endforeach
  </div>
@endif

<div class="card">
  <h3>Stok saat ini</h3>
  @if ($levels->isEmpty())
    <p class="muted">Belum ada barang stok. Hubungi admin.</p>
  @else
    <table class="data-table">
      <thead><tr><th>Barang</th><th class="num">Stok</th><th></th><th></th></tr></thead>
      <tbody>
        @foreach ($levels as $row)
          @php($level = $row['level'])
          <tr>
            <td>{{ $row['item']->name }}</td>
            <td class="num">{{ $q($level?->quantity ?? 0) }} {{ $row['item']->unit }}</td>
            <td>@if ($level?->isLow())<span class="badge badge-danger">Menipis</span>@endif
              @if (\App\Services\Stok\AutoUsage::covers($row['item'], $outlet))<span class="badge badge-muted">Otomatis POS</span>@endif</td>
            <td class="num"><a class="btn btn-outline btn-sm" href="{{ route('karyawan.stock.edit', [$row['item'], 'outlet' => $outlet->id]) }}" aria-label="Atur stok {{ $row['item']->name }}">Atur</a></td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</div>

<div class="card">
  <h3>Catatan hari ini</h3>
  @if ($today->isEmpty())
    <p class="muted">Belum ada pemakaian atau barang masuk yang dicatat hari ini.</p>
  @else
    <table class="data-table">
      <thead><tr><th>Jam</th><th>Barang</th><th class="num">Jumlah</th><th>Oleh</th><th></th></tr></thead>
      <tbody>
        @foreach ($today as $m)
          <tr>
            <td>{{ $m->created_at->format('H:i') }}</td>
            <td>{{ $m->item->name }} <span class="small muted">· {{ $m->type->label() }}{{ $m->outletShift ? ' · '.$m->outletShift->label : '' }}</span></td>
            <td class="num">{{ \App\Services\Stok\Quantity::signed($m->quantity) }} {{ $m->item->unit }}</td>
            <td>{{ $m->actorLabel() }}</td>
            <td>
              @if ($m->employee_id === $employee->id)
                <form method="post" action="{{ route('karyawan.stock.destroy', $m) }}" onsubmit="return confirm('Batalkan catatan ini? Pembatalan dilaporkan ke admin.')">
                  @csrf @method('DELETE')
                  <button class="btn btn-danger btn-sm" type="submit">Batal</button>
                </form>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</div>
@endsection

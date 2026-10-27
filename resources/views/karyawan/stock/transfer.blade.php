@extends('layouts.karyawan')

@section('title', 'Transfer Stok')
@section('container-class', 'narrow')

@section('content')
@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
@include('karyawan.stock.partials.nav', ['title' => 'Transfer · '.$outlet->shortName()])

<div class="card">
  <h3>Kirim barang ke outlet lain</h3>
  <p class="muted small" style="margin-top:0">Stok {{ $outlet->name }} langsung berkurang. Stok outlet tujuan bertambah setelah karyawan di sana mengonfirmasi penerimaan.</p>
  @if ($destinations->isEmpty())
    <p class="muted">Tidak ada outlet tujuan lain yang aktif.</p>
  @else
    <form method="post" action="{{ route('karyawan.stock.transfers.store') }}">
      @csrf
      <input type="hidden" name="from_outlet_id" value="{{ $outlet->id }}">
      <label for="to_outlet_id">Outlet tujuan</label>
      <select id="to_outlet_id" name="to_outlet_id" required>
        @foreach ($destinations as $id => $name)<option value="{{ $id }}" @selected((int) old('to_outlet_id') === $id)>{{ $name }}</option>@endforeach
      </select>

      <table class="data-table" style="margin-top:12px">
        <thead><tr><th>Barang</th><th class="num">Stok</th><th class="num">Kirim</th></tr></thead>
        <tbody>
          @foreach ($items as $item)
            <tr>
              <td><label for="item-{{ $item->id }}" style="margin:0; font-weight:400">{{ $item->name }}</label></td>
              <td class="num small muted">{{ $q($stock[$item->id] ?? 0) }} {{ $item->unit }}</td>
              <td class="num">
                <input class="qty" id="item-{{ $item->id }}" type="number" name="items[{{ $item->id }}]" value="{{ old("items.{$item->id}") }}"
                  min="0" step="0.01" inputmode="decimal" placeholder="0" aria-label="Jumlah {{ $item->name }} ({{ $item->unit }})">
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <label for="note">Catatan (opsional)</label>
      <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255" placeholder="mis. dibawa oleh ABC">
      <button class="btn btn-block" type="submit">Kirim</button>
    </form>
  @endif
</div>

<div class="card">
  <h3>Riwayat transfer outlet ini</h3>
  @if ($recent->isEmpty())
    <p class="muted">Belum ada transfer.</p>
  @else
    @foreach ($recent as $t)
      @php($outgoing = $t->from_outlet_id === $outlet->id)
      <div style="border-top:1px solid var(--line); padding:10px 0">
        <strong>{{ $outgoing ? 'Ke '.$t->toOutlet->name : 'Dari '.$t->fromOutlet->name }}</strong>
        <span @class(['badge', 'badge-warn' => $t->isOpen()])>{{ $t->status->label() }}</span>
        <div class="small muted">{{ $t->sent_at->translatedFormat('d M H:i') }} · dikirim {{ $t->sender?->code ?? '—' }}</div>
        <div class="small">{{ $t->items->map(fn ($l) => $l->item->name.' '.$q($l->quantity).' '.$l->item->unit)->implode(', ') }}</div>
        @if ($t->isOpen() && $outgoing && $t->sent_by === $employee->id)
          <form method="post" action="{{ route('karyawan.stock.transfers.cancel', $t) }}" onsubmit="return confirm('Batalkan transfer? Stok kembali ke outlet ini.')" style="margin-top:6px">
            @csrf
            <button class="btn btn-danger btn-sm" type="submit">Batalkan</button>
          </form>
        @elseif ($t->isOpen() && ! $outgoing && $t->sent_by !== $employee->id)
          <form method="post" action="{{ route('karyawan.stock.transfers.receive', $t) }}" onsubmit="return confirm('Barang sudah diterima dan jumlahnya sesuai?')" style="margin-top:6px">
            @csrf
            <button class="btn btn-sm" type="submit">Konfirmasi diterima</button>
          </form>
        @endif
      </div>
    @endforeach
  @endif
</div>
@endsection

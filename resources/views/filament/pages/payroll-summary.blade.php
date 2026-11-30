@php($rp = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.'))
<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex; flex-wrap:wrap; gap:.75rem; align-items:end">
            <x-filament::input.wrapper>
                <x-filament::input type="date" wire:model.live="from" aria-label="Dari tanggal" />
            </x-filament::input.wrapper>
            <x-filament::input.wrapper>
                <x-filament::input type="date" wire:model.live="to" aria-label="Sampai tanggal" />
            </x-filament::input.wrapper>
            <x-filament::button size="sm" color="gray" wire:click="applyPeriod(0)">Periode ini</x-filament::button>
            <x-filament::button size="sm" color="gray" wire:click="applyPeriod(1)">Periode lalu</x-filament::button>
        </div>
        <p style="margin-top:.75rem; font-size:.875rem; opacity:.75">
            {{ $rangeFrom->translatedFormat('d M Y') }} – {{ $rangeTo->translatedFormat('d M Y') }}
            (tutup buku gaji tiap tanggal {{ $cutoffDay }}) ·
            Upah per shift saat ini <strong>{{ $rp($currentRate) }}</strong>
            @if ($rates->isNotEmpty())
                (riwayat: {{ $rates->map(fn ($r) => $rp($r->amount).' mulai '.$r->effective_from->translatedFormat('d M Y'))->implode(', ') }})
            @endif
            · Bonus mengikuti <a href="{{ $bonusTiersUrl }}" style="text-decoration:underline">tingkat bonus omset</a>
            (per shift, satu tingkat tertinggi yang tercapai oleh omset bersih = total transaksi − minus selisih).
            · <a href="{{ $outletsUrl }}" style="text-decoration:underline">Tunjangan PIC</a> diatur per outlet (nominal tetap per periode, dihitung bila tanggal tutup buku ada di rentang)
            · <a href="{{ $latePenaltyUrl }}" style="text-decoration:underline">Potongan telat</a> per absen masuk ({{ $lateDeducts ? 'memotong gaji' : 'hanya informasi, tidak memotong gaji' }})
            · <a href="{{ $adjustmentsUrl }}" style="text-decoration:underline">Bonus &amp; potongan lain</a> diisi manual (mis. bonus performa).
        </p>
    </x-filament::section>

    @if ($payment)
        <x-filament::callout color="success" icon="heroicon-o-check-badge">
            <x-slot name="heading">Sudah dibayar</x-slot>
            <x-slot name="description">
                Ditandai dibayar {{ $payment->paid_at->translatedFormat('d M Y H:i') }} oleh {{ $payment->payer?->username ?? '—' }}.
                Angka di bawah adalah snapshot saat pembayaran, dan rekap pembukuan di rentang ini terkunci.
            </x-slot>
        </x-filament::callout>
    @elseif ($overlapsPayment)
        <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle">
            <x-slot name="heading">Rentang ini bertumpuk dengan pembayaran sebelumnya</x-slot>
            <x-slot name="description">Sebagian tanggal sudah dibayar. Pilih rentang yang sama persis dengan riwayat pembayaran di bawah, atau mulai setelah tanggal terakhir yang dibayar.</x-slot>
        </x-filament::callout>
    @endif

    @if ($flagged > 0 && ! $payment)
        <x-filament::callout color="danger" icon="heroicon-o-flag">
            <x-slot name="heading">{{ $flagged }} rekap belum ditinjau di rentang ini</x-slot>
            <x-slot name="description">
                Shift dari rekap yang ditandai "perlu ditinjau" (mis. petugas tidak terjadwal) <strong>tidak dihitung</strong> sampai ditinjau.
                Buka <a href="{{ $bookkeepingUrl }}" style="text-decoration:underline">Pembukuan</a>, filter "Hanya yang perlu ditinjau", lalu matikan tanda setelah dicek.
            </x-slot>
        </x-filament::callout>
    @endif

    @if ($unchecked > 0 && ! $payment)
        <x-filament::callout color="warning" icon="heroicon-o-clipboard-document-check">
            <x-slot name="heading">{{ $unchecked }} rekap belum dicek lengkap oleh manajer</x-slot>
            <x-slot name="description">
                Gaji rentang ini baru bisa ditandai dibayar setelah manajer mencentang semua bagian tiap rekap.
                Buka <a href="{{ $bookkeepingUrl }}" style="text-decoration:underline">Pembukuan</a>, filter "Hanya yang belum dicek lengkap".
            </x-slot>
        </x-filament::callout>
    @endif

    @if ($summaries->isEmpty())
        <x-filament::empty-state icon="heroicon-o-calculator" heading="Belum ada gaji (shift, tunjangan, atau bonus/potongan) pada rentang ini" />
    @else
        <x-filament::section>
            <div style="overflow-x:auto">
                <table style="width:100%; border-collapse:collapse; font-size:.875rem">
                    <thead>
                        <tr style="text-align:left; border-bottom:1px solid rgba(127,127,127,.3)">
                            <th style="padding:.5rem">Kode</th>
                            <th style="padding:.5rem">Nama</th>
                            <th style="padding:.5rem; text-align:right">Shift</th>
                            <th style="padding:.5rem; text-align:right">Upah shift</th>
                            <th style="padding:.5rem; text-align:right">Shift capai target</th>
                            <th style="padding:.5rem; text-align:right">Bonus</th>
                            <th style="padding:.5rem; text-align:right">Tunjangan PIC</th>
                            <th style="padding:.5rem; text-align:right">Potongan telat{{ $lateDeducts ? '' : ' (info)' }}</th>
                            <th style="padding:.5rem; text-align:right">Bonus/potongan lain</th>
                            <th style="padding:.5rem; text-align:right">Total gaji</th>
                            <th style="padding:.5rem"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($summaries as $s)
                            <tr style="border-bottom:1px solid rgba(127,127,127,.15)">
                                <td style="padding:.5rem; font-weight:600">{{ $s->employee->code }}</td>
                                <td style="padding:.5rem">{{ $s->employee->name }}</td>
                                <td style="padding:.5rem; text-align:right">{{ $s->shiftCount }}</td>
                                <td style="padding:.5rem; text-align:right; white-space:nowrap" title="{{ $s->rateLabel() }}">{{ $rp($s->shiftPay()) }}</td>
                                <td style="padding:.5rem; text-align:right">{{ $s->bonusShiftCount() }}</td>
                                <td style="padding:.5rem; text-align:right; white-space:nowrap">{{ $rp($s->bonusTotal()) }}</td>
                                <td style="padding:.5rem; text-align:right; white-space:nowrap" title="{{ collect($s->picLines)->map(fn ($l) => $l['label'] ?? $l['outlet'])->implode(', ') }}">{{ $rp($s->picTotal()) }}</td>
                                <td style="padding:.5rem; text-align:right; white-space:nowrap" title="{{ count($s->lateLines) }}× telat">@if ($s->lateDeducts){{ $s->lateTotal() > 0 ? '−'.$rp($s->lateTotal()) : $rp(0) }}@else<span style="opacity:.6">{{ $rp($s->lateTotal()) }}</span>@endif</td>
                                <td style="padding:.5rem; text-align:right; white-space:nowrap" title="{{ collect($s->adjustmentLines)->pluck('note')->implode('; ') }}">{{ $s->adjustmentTotal() < 0 ? '−'.$rp(-$s->adjustmentTotal()) : $rp($s->adjustmentTotal()) }}</td>
                                <td style="padding:.5rem; text-align:right; white-space:nowrap; font-weight:700">{{ $rp($s->total()) }}</td>
                                <td style="padding:.5rem; text-align:right">
                                    <x-filament::link size="sm" icon="heroicon-o-document-text" target="_blank" rel="noopener"
                                        :href="route('payslips.print', ['employee' => $s->employee, 'from' => $rangeFrom->toDateString(), 'to' => $rangeTo->toDateString()])">Slip</x-filament::link>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr style="font-weight:700; border-top:2px solid rgba(127,127,127,.4)">
                            <td style="padding:.5rem" colspan="2">Total ({{ $summaries->count() }} karyawan)</td>
                            <td style="padding:.5rem; text-align:right">{{ $totals['shifts'] }}</td>
                            <td style="padding:.5rem; text-align:right; white-space:nowrap">{{ $rp($totals['shiftPay']) }}</td>
                            <td style="padding:.5rem"></td>
                            <td style="padding:.5rem; text-align:right; white-space:nowrap">{{ $rp($totals['bonus']) }}</td>
                            <td style="padding:.5rem; text-align:right; white-space:nowrap">{{ $rp($totals['pic']) }}</td>
                            <td style="padding:.5rem; text-align:right; white-space:nowrap">@if ($lateDeducts){{ $totals['late'] > 0 ? '−'.$rp($totals['late']) : $rp(0) }}@else<span style="opacity:.6">{{ $rp($totals['late']) }}</span>@endif</td>
                            <td style="padding:.5rem; text-align:right; white-space:nowrap">{{ $totals['adjustment'] < 0 ? '−'.$rp(-$totals['adjustment']) : $rp($totals['adjustment']) }}</td>
                            <td style="padding:.5rem; text-align:right; white-space:nowrap">{{ $rp($totals['total']) }}</td>
                            <td style="padding:.5rem"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-filament::section>
    @endif

    @if ($history->isNotEmpty())
        <x-filament::section heading="Riwayat pembayaran gaji">
            <table style="width:100%; border-collapse:collapse; font-size:.875rem">
                <thead>
                    <tr style="text-align:left; border-bottom:1px solid rgba(127,127,127,.3)">
                        <th style="padding:.5rem">Rentang</th>
                        <th style="padding:.5rem">Dibayar</th>
                        <th style="padding:.5rem; text-align:right">Karyawan</th>
                        <th style="padding:.5rem; text-align:right">Total</th>
                        <th style="padding:.5rem"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($history as $h)
                        <tr style="border-bottom:1px solid rgba(127,127,127,.15)">
                            <td style="padding:.5rem">{{ $h->period_start->translatedFormat('d M') }} – {{ $h->period_end->translatedFormat('d M Y') }}</td>
                            <td style="padding:.5rem">{{ \Illuminate\Support\Carbon::parse($h->paid_at)->translatedFormat('d M Y') }}</td>
                            <td style="padding:.5rem; text-align:right">{{ $h->employees }}</td>
                            <td style="padding:.5rem; text-align:right; white-space:nowrap">{{ $rp((int) $h->total) }}</td>
                            <td style="padding:.5rem; text-align:right">
                                <x-filament::link size="sm" tag="button" wire:click="applyRange('{{ $h->period_start->toDateString() }}', '{{ $h->period_end->toDateString() }}')">Buka</x-filament::link>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>

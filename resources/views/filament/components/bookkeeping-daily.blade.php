{{-- Pembukuan: pilihan tampilan Per hari / Per shift + tabel total per tanggal (seperti sheet REKAP ONLINE). Klik tanggal = buka rekap per shift tanggal itu. --}}
@php
    $rp = fn ($v) => ((int) $v < 0 ? '-' : '').'Rp'.number_format(abs((int) $v), 0, ',', '.');
    $fields = ['transaksi' => 'Transaksi', ...\App\Models\BookkeepingEntry::RECEIPT_FIELDS];
    $online = array_keys(\App\Models\BookkeepingEntry::ONLINE_FIELDS);
    $sum = fn (string $field) => array_sum(array_map(fn ($r) => (int) $r->{$field}, $rows));
@endphp
<div style="display:flex; flex-direction:column; gap:1rem">
    <style>
        .bd-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.75rem; }
        .bd-head .fi-tabs { margin-inline:0; }
        .bd-review { display:flex; align-items:center; gap:.5rem; }
        .bd-note { padding:.05rem .45rem; border-radius:999px; font-size:.75rem; font-weight:600; color:#B3261E; background:rgb(179 38 30 / .1); }
        .dark .bd-note { color:#f87171; background:rgb(248 113 113 / .15); }
        .bd-wrap { overflow-x:auto; border-radius:.75rem; border:1px solid rgb(0 0 0 / .08); background:#fff; }
        .bd-table { width:100%; border-collapse:collapse; font-size:.85rem; white-space:nowrap; }
        .bd-table th, .bd-table td { padding:.5rem .75rem; border-bottom:1px solid rgb(0 0 0 / .06); }
        .bd-table th { font-weight:600; text-align:left; background:rgb(0 0 0 / .03); }
        .bd-table .num { text-align:right; font-variant-numeric:tabular-nums; }
        .bd-table .online { background:rgb(31 92 58 / .05); }
        .bd-table tbody tr { cursor:pointer; }
        .bd-table tbody tr:hover td { background:rgb(31 92 58 / .09); }
        .bd-table tfoot td { font-weight:700; background:rgb(0 0 0 / .03); border-bottom:0; }
        .bd-date { font-weight:600; color:#1F5C3A; text-decoration:underline; text-underline-offset:2px; }
        .bd-danger { color:#B3261E; font-weight:600; }
        .bd-ok { color:#1F5C3A; }
        .bd-warn { color:#B45309; }
        .bd-empty { padding:2rem; text-align:center; color:#5B6B61; }
        .dark .bd-wrap { background:rgb(255 255 255 / .05); border-color:rgb(255 255 255 / .1); }
        .dark .bd-table th, .dark .bd-table tfoot td { background:rgb(255 255 255 / .05); }
        .dark .bd-table th, .dark .bd-table td { border-color:rgb(255 255 255 / .08); }
        .dark .bd-table .online { background:rgb(143 211 168 / .06); }
        .dark .bd-table tbody tr:hover td { background:rgb(143 211 168 / .12); }
        .dark .bd-date, .dark .bd-ok { color:#8fd3a8; }
        .dark .bd-danger { color:#f87171; }
        .dark .bd-warn { color:#fbbf24; }
        .dark .bd-empty { color:rgb(255 255 255 / .6); }
    </style>

    <div class="bd-head">
        <x-filament::tabs>
            <x-filament::tabs.item :active="$mode !== 'shift'" icon="heroicon-o-calendar-days" wire:click="setMode('hari')">Per hari</x-filament::tabs.item>
            <x-filament::tabs.item :active="$mode === 'shift'" icon="heroicon-o-queue-list" wire:click="setMode('shift')">Per shift</x-filament::tabs.item>
        </x-filament::tabs>
        @if ($mode === 'shift' && $canReturn)
            <x-filament::button size="sm" color="gray" icon="heroicon-m-arrow-left" wire:click="setMode('hari')">Kembali ke rekap per hari</x-filament::button>
        @endif
    </div>

    @if ($mode !== 'shift')
        <div class="bd-wrap">
            @if (! $rows)
                <div class="bd-empty">Belum ada rekap pada periode ini.</div>
            @else
                <table class="bd-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            @if ($showOutlet)<th>Outlet</th>@endif
                            <th class="num">Shift</th>
                            @foreach ($fields as $field => $label)
                                <th @class(['num', 'online' => in_array($field, $online)])>{{ $label }}</th>
                            @endforeach
                            <th class="num">Selisih</th>
                            <th>Krosscek</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="bd-{{ $row->entry_date }}-{{ $row->outlet_id }}" wire:click="openDay('{{ $row->entry_date }}', {{ (int) $row->outlet_id }})" title="Lihat rekap per shift">
                                <td><span class="bd-date">{{ \Carbon\CarbonImmutable::parse($row->entry_date)->translatedFormat('D, j M Y') }}</span></td>
                                @if ($showOutlet)<td>{{ $outletNames[$row->outlet_id] ?? '—' }}</td>@endif
                                <td class="num">{{ $row->shifts }}</td>
                                @foreach ($fields as $field => $label)
                                    <td @class(['num', 'online' => in_array($field, $online)])>{{ $rp($row->{$field}) }}</td>
                                @endforeach
                                <td @class(['num', 'bd-danger' => (int) $row->selisih !== 0, 'bd-ok' => (int) $row->selisih === 0])>{{ $rp($row->selisih) }}</td>
                                <td>
                                    <div class="bd-review">
                                        @if ($row->reviewed == $row->shifts)
                                            <span class="bd-ok">✓ Ditinjau</span>
                                        @else
                                            <span class="bd-warn">{{ $row->reviewed ? $row->reviewed.'/'.$row->shifts.' ditinjau' : 'Belum' }}</span>
                                        @endif
                                        @if ($row->noted)
                                            <span class="bd-note" title="Shift dengan catatan manajer untuk owner">{{ $row->noted }} catatan</span>
                                        @endif
                                        @if ($canReview)
                                            <x-filament::button size="xs" :color="$row->reviewed == $row->shifts ? 'gray' : 'success'" :outlined="$row->reviewed == $row->shifts"
                                                wire:click.stop="mountAction('reviewDay', {{ \Illuminate\Support\Js::from(['date' => $row->entry_date, 'outlet' => (int) $row->outlet_id]) }})">
                                                {{ $row->reviewed == $row->shifts ? 'Batalkan' : 'Tandai ditinjau' }}
                                            </x-filament::button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td @if ($showOutlet) colspan="2" @endif>Total</td>
                            <td class="num">{{ $sum('shifts') }}</td>
                            @foreach ($fields as $field => $label)
                                <td @class(['num', 'online' => in_array($field, $online)])>{{ $rp($sum($field)) }}</td>
                            @endforeach
                            <td @class(['num', 'bd-danger' => $sum('selisih') !== 0])>{{ $rp($sum('selisih')) }}</td>
                            <td>{{ $sum('reviewed') }}/{{ $sum('shifts') }} ditinjau</td>
                        </tr>
                    </tfoot>
                </table>
            @endif
        </div>
    @endif

    {{-- Modal aksi (Tandai ditinjau) biasanya ikut dirender tabel; di tampilan per hari tabelnya disembunyikan. --}}
    @if ($mode !== 'shift')
        <x-filament-actions::modals />
    @endif
</div>

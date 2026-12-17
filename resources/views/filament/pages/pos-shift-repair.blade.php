<x-filament-panels::page>
    <style>
        .psr-toolbar { display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; margin-bottom:1rem }
        .psr-toolbar .psr-toggle { display:flex; gap:.4rem; align-items:center; font-size:.85rem; margin-left:auto; cursor:pointer }
        .psr-wrap { overflow-x:auto; border:1px solid rgba(127,127,127,.2); border-radius:.75rem; transition:opacity .15s }
        .psr-table { width:100%; min-width:60rem; border-collapse:collapse; font-size:.875rem }
        .psr-table th { padding:.6rem .75rem; text-align:left; font-weight:600; font-size:.75rem; text-transform:uppercase; letter-spacing:.03em; opacity:.65; white-space:nowrap; background:rgba(127,127,127,.06); border-bottom:1px solid rgba(127,127,127,.2) }
        .psr-table td { padding:.65rem .75rem; vertical-align:middle; border-bottom:1px solid rgba(127,127,127,.12) }
        .psr-table tbody tr:last-child td { border-bottom:0 }
        .psr-table tbody tr:hover { background:rgba(127,127,127,.05) }
        .psr-table tr.psr-active { background:rgba(22,163,74,.07) }
        .psr-table tr.psr-picked { background:rgba(220,38,38,.07) }
        .psr-num { text-align:right !important; white-space:nowrap; font-variant-numeric:tabular-nums }
        .psr-sub { display:block; font-size:.75rem; opacity:.6; margin-top:.15rem; white-space:nowrap }
        .psr-names { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; max-width:18rem }
        .psr-check { display:flex; padding:.25rem; cursor:pointer }
        .psr-badges { display:flex; flex-wrap:wrap; gap:.25rem }
        .psr-ok { font-weight:600; color:rgb(21,128,61) }
        .psr-err { font-weight:600; color:rgb(220,38,38) }
        .psr-footer { display:flex; flex-wrap:wrap; gap:.75rem; align-items:center; margin-top:1rem }
        .psr-hint { opacity:.7; font-size:.85rem }
        .psr-error { padding:.75rem 1rem; border-radius:.5rem; background:rgba(220,38,38,.1); color:rgb(185,28,28) }
        .psr-loading { display:flex; gap:.5rem; align-items:center; opacity:.75; padding:2rem 0; justify-content:center }
        .psr-skel { height:2.75rem; border-radius:.5rem; background:rgba(127,127,127,.1); margin-bottom:.5rem; animation:psr-pulse 1.2s ease-in-out infinite }
        @keyframes psr-pulse { 50% { opacity:.4 } }
    </style>

    <x-filament::section heading="Shift yang belum ditutup di POS"
        description="Untuk shift yang tidak bisa di-End Shift dari aplikasi kasir. Uang akhir terisi dari total expected POS, ubah bila uang fisik berbeda. Jam selesai tercatat saat tombol ditekan.">
        <x-slot name="afterHeader">
            <div style="display:flex; gap:.5rem; align-items:center">
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="outlet" aria-label="Outlet POS">
                        @foreach ($outlets as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="reload" wire:loading.attr="disabled" wire:target="reload,outlet">Muat ulang</x-filament::button>
            </div>
        </x-slot>

        <div wire:init="loadRows">
            @if (! $loaded && ! $error)
                <div class="psr-loading">
                    <x-filament::loading-indicator style="width:1.25rem; height:1.25rem" /> Mengambil data dari POS… (bisa sampai ±10 detik)
                </div>
                @for ($i = 0; $i < 5; $i++)<div class="psr-skel"></div>@endfor
            @elseif ($error)
                <div class="psr-error">{{ $error }}</div>
            @elseif ($rows === [])
                <p style="opacity:.7">Tidak ada shift terbuka dalam {{ \App\Services\Kasir\PosOpenShifts::LOOKBACK_DAYS }} hari terakhir. 🎉</p>
            @else
                @php($closable = collect($rows)->where('active', false)->count())
                <div class="psr-toolbar">
                    <x-filament::badge :color="$closable ? 'danger' : 'success'">{{ $closable }} shift tertinggal</x-filament::badge>
                    <x-filament::button size="sm" color="gray" wire:click="pickEmpty">Pilih yang kosong</x-filament::button>
                    <x-filament::button size="sm" color="gray" wire:click="pickAll">Pilih semua</x-filament::button>
                    <x-filament::button size="sm" color="gray" x-on:click="$wire.selected = []">Kosongkan pilihan</x-filament::button>
                    <label class="psr-toggle">
                        <x-filament::input.checkbox wire:model.live="allowActive" /> Izinkan tutup shift aktif (terbaru)
                    </label>
                </div>

                <div class="psr-wrap" wire:loading.style="opacity:.5" wire:target="outlet,reload">
                    <table class="psr-table">
                        <thead>
                            <tr>
                                <th style="width:2.5rem"></th>
                                <th>Mulai</th>
                                <th>Kasir</th>
                                <th>Transaksi</th>
                                <th class="psr-num">Expected</th>
                                <th>Uang akhir (Rp)</th>
                                <th style="min-width:9rem">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php($locked = $row['active'] && ! $allowActive)
                                @php($res = $results[$row['id']] ?? null)
                                <tr wire:key="shift-{{ $row['id'] }}" @class(['psr-active' => $row['active']])
                                    x-bind:class="{ 'psr-picked': $wire.selected.includes(@js($row['id'])) }">
                                    <td>
                                        <label class="psr-check">
                                            <x-filament::input.checkbox wire:model="selected" value="{{ $row['id'] }}" :disabled="$locked" />
                                        </label>
                                    </td>
                                    <td style="white-space:nowrap">
                                        <strong>{{ $row['start'] }}</strong>
                                        @if ($row['next_start'])<span class="psr-sub" title="Sudah ada shift lain yang dibuka sesudah shift ini">Shift berikut: {{ $row['next_start'] }}</span>@endif
                                    </td>
                                    <td>
                                        <span class="psr-names" title="{{ $row['cashiers'] }}">{{ $row['cashiers'] ?: '—' }}</span>
                                    </td>
                                    <td style="white-space:nowrap">
                                        @if ($row['empty'])
                                            <x-filament::badge color="gray" size="sm">Kosong</x-filament::badge>
                                        @else
                                            {{ $row['transactions'] }} trx
                                            <span class="psr-sub">Terakhir {{ $row['last_transaction'] }}</span>
                                        @endif
                                    </td>
                                    <td class="psr-num">Rp{{ number_format($row['expected'], 0, ',', '.') }}</td>
                                    <td>
                                        <x-filament::input.wrapper style="width:9rem" :disabled="$locked">
                                            <x-filament::input type="number" min="0" step="1" wire:model="cash.{{ $row['id'] }}" :disabled="$locked" style="text-align:right" />
                                        </x-filament::input.wrapper>
                                    </td>
                                    <td>
                                        <div class="psr-badges">
                                            @if ($res)
                                                <span class="{{ $res[0] === 'ok' ? 'psr-ok' : 'psr-err' }}">{{ $res[1] }}</span>
                                            @elseif ($row['active'])
                                                <x-filament::badge color="success" size="sm" tooltip="Shift terbaru di outlet: tutup dari aplikasi kasir">Shift aktif</x-filament::badge>
                                            @endif
                                            @if ($row['auto_duplicate'] && ! $res)
                                                <x-filament::badge color="warning" size="sm" tooltip="Kosong, berisi banyak kasir, dibuka di pergantian jam">Shift dobel?</x-filament::badge>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="psr-footer">
                    <x-filament::button color="danger" icon="heroicon-o-lock-closed" wire:click="closeSelected"
                        wire:confirm="Tutup semua shift yang dipilih? Ini tidak bisa dibatalkan dari panel." wire:loading.attr="disabled" wire:target="closeSelected"
                        x-bind:disabled="$wire.selected.length === 0">
                        Tutup shift terpilih
                    </x-filament::button>
                    <span class="psr-hint"><span x-text="$wire.selected.length">{{ count($selected) }}</span> dipilih</span>
                    <span class="psr-hint" wire:loading wire:target="closeSelected">Menutup shift di POS…</span>
                </div>
            @endif
        </div>
    </x-filament::section>

    @if ($results !== [])
        <x-filament::section heading="Hasil terakhir" collapsible>
            <ul style="font-size:.85rem">
                @foreach ($results as $id => $res)
                    <li><code>{{ \Illuminate\Support\Str::limit($id, 8, '') }}</code> — <span class="{{ $res[0] === 'ok' ? 'psr-ok' : 'psr-err' }}">{{ $res[1] }}</span></li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>

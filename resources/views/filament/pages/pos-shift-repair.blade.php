<x-filament-panels::page>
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
                <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="reload" wire:loading.attr="disabled">Muat ulang</x-filament::button>
            </div>
        </x-slot>

        <div wire:loading.flex wire:target="outlet,reload" style="gap:.5rem; align-items:center; opacity:.7; margin-bottom:.75rem">
            <x-filament::loading-indicator style="width:1.25rem; height:1.25rem" /> Mengambil data dari POS…
        </div>

        @if ($error)
            <div style="padding:.75rem 1rem; border-radius:.5rem; background:rgba(220,38,38,.1); color:rgb(185,28,28)">{{ $error }}</div>
        @elseif ($rows === [])
            <p style="opacity:.7">Tidak ada shift terbuka dalam {{ \App\Services\Kasir\PosOpenShifts::LOOKBACK_DAYS }} hari terakhir. 🎉</p>
        @else
            @php($closable = collect($rows)->where('active', false)->count())
            <div style="display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; margin-bottom:.75rem">
                <x-filament::badge :color="$closable ? 'danger' : 'success'">{{ $closable }} shift tertinggal</x-filament::badge>
                <x-filament::button size="sm" color="gray" wire:click="pickEmpty">Pilih yang kosong</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="pickAll">Pilih semua</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="$set('selected', [])">Kosongkan pilihan</x-filament::button>
                <label style="display:flex; gap:.35rem; align-items:center; font-size:.85rem; margin-left:auto">
                    <x-filament::input.checkbox wire:model.live="allowActive" /> Izinkan tutup shift aktif (terbaru)
                </label>
            </div>

            <div style="overflow-x:auto">
                <table class="fi-ta-table" style="width:100%; font-size:.85rem; min-width:56rem">
                    <thead>
                        <tr>
                            <th></th>
                            <th style="text-align:left">Mulai</th>
                            <th style="text-align:left">Kasir</th>
                            <th style="text-align:right">Trx</th>
                            <th style="text-align:left">Trx terakhir</th>
                            <th style="text-align:right">Expected</th>
                            <th style="text-align:left">Uang akhir (Rp)</th>
                            <th style="text-align:left">Catatan</th>
                            <th style="text-align:left">Hasil</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php($locked = $row['active'] && ! $allowActive)
                            <tr wire:key="shift-{{ $row['id'] }}" @style(['background: rgba(22,163,74,.07)' => $row['active']])>
                                <td><x-filament::input.checkbox wire:model.live="selected" value="{{ $row['id'] }}" :disabled="$locked" /></td>
                                <td style="white-space:nowrap">{{ $row['start'] }}</td>
                                <td>{{ $row['cashiers'] ?: '—' }}</td>
                                <td style="text-align:right">{{ $row['transactions'] }}</td>
                                <td style="white-space:nowrap">{{ $row['last_transaction'] ?? '—' }}</td>
                                <td style="text-align:right; white-space:nowrap">Rp{{ number_format($row['expected'], 0, ',', '.') }}</td>
                                <td>
                                    <x-filament::input.wrapper style="width:9rem">
                                        <x-filament::input type="number" min="0" step="1" wire:model="cash.{{ $row['id'] }}" :disabled="$locked" />
                                    </x-filament::input.wrapper>
                                </td>
                                <td>
                                    <div style="display:flex; flex-wrap:wrap; gap:.25rem">
                                        @if ($row['active'])<x-filament::badge color="success" size="sm">Shift aktif — tutup dari aplikasi kasir</x-filament::badge>@endif
                                        @if ($row['empty'])<x-filament::badge color="gray" size="sm">Kosong</x-filament::badge>@endif
                                        @if ($row['next_start'])<x-filament::badge color="warning" size="sm">Sudah ada shift sesudahnya ({{ $row['next_start'] }})</x-filament::badge>@endif
                                        @if ($row['auto_duplicate'])<x-filament::badge color="warning" size="sm">Kemungkinan shift dobel</x-filament::badge>@endif
                                    </div>
                                </td>
                                <td>
                                    @if ($res = $results[$row['id']] ?? null)
                                        <span style="font-weight:600; color: {{ $res[0] === 'ok' ? 'rgb(21,128,61)' : 'rgb(220,38,38)' }}">{{ $res[1] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div style="display:flex; gap:.75rem; align-items:center; margin-top:1rem">
                <x-filament::button color="danger" icon="heroicon-o-lock-closed" wire:click="closeSelected"
                    wire:confirm="Tutup semua shift yang dipilih? Ini tidak bisa dibatalkan dari panel." wire:loading.attr="disabled" wire:target="closeSelected">
                    Tutup shift terpilih
                </x-filament::button>
                <span style="opacity:.7; font-size:.85rem">{{ count($selected) }} dipilih</span>
            </div>
        @endif
    </x-filament::section>

    @if ($results !== [])
        <x-filament::section heading="Hasil terakhir" collapsible>
            <ul style="font-size:.85rem">
                @foreach ($results as $id => $res)
                    <li><code>{{ \Illuminate\Support\Str::limit($id, 8, '') }}</code> — <span style="color: {{ $res[0] === 'ok' ? 'rgb(21,128,61)' : 'rgb(220,38,38)' }}">{{ $res[1] }}</span></li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>

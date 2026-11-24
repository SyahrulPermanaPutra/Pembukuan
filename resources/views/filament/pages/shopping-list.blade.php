@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
<x-filament-panels::page>
    <x-filament::section>
        <x-filament::input.wrapper style="max-width:20rem">
            <x-filament::input.select wire:model.live="outletId" aria-label="Outlet">
                @foreach ($outlets as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>

        @if ($list)
            <p style="margin-top:.75rem; font-size:.875rem; opacity:.75">
                Untuk minggu <strong>{{ $list['week_start']->translatedFormat('d M') }} – {{ $list['week_end']->translatedFormat('d M Y') }}</strong>.
                Perlu dibeli = prediksi pemakaian seminggu + stok minimum − stok sekarang (stok minus dianggap 0), dibulatkan ke atas.
                Prediksi = rata-rata per minggu {{ $list['base_from']->translatedFormat('d M') }} – {{ $list['base_to']->translatedFormat('d M') }}
                @if ($list['factor_known'])
                    × faktor musim <strong>{{ $q($list['factor']) }}</strong> (penjualan minggu yang sama tahun lalu dibanding 4 minggu sebelumnya).
                @else
                    (tanpa faktor musim: data penjualan tahun lalu belum lengkap).
                @endif
                Sumber: <strong>POS</strong> = dari penjualan, <strong>PIC</strong> = dari pemakaian yang dicatat.
                Buka setelah opname Minggu agar stok sekarang = hitung fisik.
            </p>
        @endif
    </x-filament::section>

    @if ($list)
        <x-filament::section>
            <table style="width:100%; border-collapse:collapse; font-size:.875rem">
                <thead>
                    <tr style="text-align:left; border-bottom:1px solid rgba(127,127,127,.3)">
                        <th style="padding:.5rem">Barang</th>
                        <th style="padding:.5rem">Sumber</th>
                        <th style="padding:.5rem; text-align:right">Stok sekarang</th>
                        <th style="padding:.5rem; text-align:right">Prediksi seminggu</th>
                        <th style="padding:.5rem; text-align:right">Stok minimum</th>
                        <th style="padding:.5rem; text-align:right">Perlu dibeli</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($list['rows'] as $row)
                        <tr style="border-bottom:1px solid rgba(127,127,127,.15){{ $row['need'] > 0 ? '' : '; opacity:.6' }}">
                            <td style="padding:.5rem">{{ $row['item']->name }}</td>
                            <td style="padding:.5rem">{{ $row['from_pos'] ? 'POS' : 'PIC' }}</td>
                            <td style="padding:.5rem; text-align:right; {{ $row['stock'] < 0 ? 'color:rgb(220,38,38)' : '' }}">{{ $q($row['stock']) }} {{ $row['item']->unit }}</td>
                            <td style="padding:.5rem; text-align:right">{{ $q($row['forecast']) }}</td>
                            <td style="padding:.5rem; text-align:right">{{ $q($row['minimum']) }}</td>
                            <td style="padding:.5rem; text-align:right; font-weight:700">{{ $row['need'] > 0 ? $q($row['need']).' '.$row['item']->unit : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @else
        <x-filament::section>Belum ada outlet aktif.</x-filament::section>
    @endif
</x-filament-panels::page>

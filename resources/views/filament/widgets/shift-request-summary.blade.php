<x-filament-widgets::widget>
    <x-filament::section heading="Ringkasan request karyawan"
        :description="'Angka = tanggal. ' . ($withoutRequest ? $withoutRequest . ' karyawan parttime belum mengisi request.' : 'Semua parttime sudah mengisi.')">
        <x-slot name="afterHeader">
            <div style="display:flex; gap:.5rem">
                @if (count($lines) > 1)
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="lineId" aria-label="Lini bisnis">
                            <option value="">{{ \App\Models\BusinessLine::default()->name }}</option>
                            @foreach ($lines as $id => $name)
                                @continue($id === \App\Models\BusinessLine::defaultId())
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                @endif
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="month" aria-label="Bulan">
                        @foreach (\App\Support\IndonesianCalendar::MONTHS as $m => $label)
                            <option value="{{ $m }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="year" aria-label="Tahun">
                        @foreach (range(now()->year - 1, now()->year + 1) as $y)
                            <option value="{{ $y }}">{{ $y }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
        </x-slot>

        <div style="overflow-x:auto">
            <table class="fi-ta-table" style="width:100%; font-size:.85rem">
                <thead>
                    <tr>
                        <th style="text-align:left">Kode</th>
                        <th style="text-align:left">Nama</th>
                        @foreach ($columns as $c)
                            <th style="text-align:left">{{ ucfirst($c) }}</th>
                        @endforeach
                        <th style="text-align:right">Hari</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td><strong>{{ $row['employee']->code }}</strong>@if ($row['employee']->is_fulltime) <x-filament::badge size="sm">FT</x-filament::badge>@endif</td>
                            <td>{{ $row['employee']->name }}</td>
                            @foreach ($columns as $c)
                                <td @style(['color: rgb(220 38 38)' => $c === 'libur' && $row['days'][$c] !== '—', 'opacity: .4' => $row['days'][$c] === '—'])>{{ $row['days'][$c] }}</td>
                            @endforeach
                            <td style="text-align:right">{{ $row['total'] ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

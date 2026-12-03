<x-filament-widgets::widget>
    <x-filament::section heading="Antrean request libur"
        description="Urutan siapa yang mengajukan libur lebih dulu per tanggal (kuota total semua outlet). Yang melebihi kuota ditolak saat generate (tetap dijadwalkan) dan harus lewat pengajuan perubahan.">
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

        @if ($days->isEmpty())
            <p style="opacity:.6">Belum ada request libur di bulan ini.</p>
        @else
            <div style="overflow-x:auto">
                <table class="fi-ta-table" style="width:100%; font-size:.85rem">
                    <thead>
                        <tr>
                            <th style="text-align:left">Tanggal</th>
                            <th style="text-align:left">Tim</th>
                            <th style="text-align:right">Urutan</th>
                            <th style="text-align:left">Karyawan</th>
                            <th style="text-align:left">Diajukan</th>
                            <th style="text-align:left">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($days as $date => $rows)
                            @foreach ($rows as $row)
                                <tr @style(['border-top: 2px solid rgba(127,127,127,.3)' => $loop->first])>
                                    <td>@if ($loop->first)<strong>{{ \Illuminate\Support\Carbon::parse($date)->format('d') }} {{ \App\Support\IndonesianCalendar::dayName(\Illuminate\Support\Carbon::parse($date)->dayOfWeekIso) }}</strong>@endif</td>
                                    <td>{{ $row['team'] }}</td>
                                    <td style="text-align:right">{{ $row['no'] }}{{ $row['quota'] ? '/'.$row['quota'] : '' }}</td>
                                    <td><strong>{{ $row['employee']->code }}</strong> {{ $row['employee']->name !== $row['employee']->code ? $row['employee']->name : '' }}</td>
                                    <td>{{ $row['at']?->format('d M H:i') ?? '—' }}</td>
                                    <td>
                                        @if ($row['rejected'])
                                            <x-filament::badge color="danger" size="sm">Melebihi kuota</x-filament::badge>
                                        @else
                                            <x-filament::badge color="success" size="sm">Masuk kuota</x-filament::badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>

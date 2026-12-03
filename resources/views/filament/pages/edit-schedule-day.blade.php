<x-filament-panels::page>
    <div style="display:flex; gap:.75rem; align-items:center; flex-wrap:wrap">
        @if (count($lines) > 1)
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="lineId" aria-label="Lini bisnis">
                    @foreach ($lines as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        @endif
        <x-filament::input.wrapper>
            <x-filament::input type="date" wire:model.live="date" aria-label="Tanggal" />
        </x-filament::input.wrapper>
        <x-filament::link :href="\App\Filament\Pages\ScheduleOverview::getUrl(['year' => (int) substr($date, 0, 4), 'month' => (int) substr($date, 5, 2), 'line' => $lineId])" icon="heroicon-o-table-cells">
            Kembali ke grid bulan ini
        </x-filament::link>
    </div>

    <x-filament::section heading="Request karyawan untuk tanggal ini" collapsible :collapsed="$requests->isEmpty()"
        description="Pedoman memilih pengganti. Karyawan yang minta libur sebaiknya tidak dipilih.">
        @if ($requests->isEmpty())
            <p style="opacity:.7">Tidak ada request khusus. Semua karyawan bebas dipilih (kecuali yang sudah terjadwal di slot lain).</p>
        @else
            <table class="fi-ta-table" style="width:100%">
                <thead><tr><th style="text-align:left">Kode</th><th style="text-align:left">Nama</th><th style="text-align:left">Tipe</th><th style="text-align:left">Request</th><th style="text-align:left">Status</th></tr></thead>
                <tbody>
                    @foreach ($requests as $r)
                        <tr>
                            <td><strong>{{ $r->employee->code }}</strong></td>
                            <td>{{ $r->employee->name }}</td>
                            <td><x-filament::badge :color="$r->employee->is_fulltime ? 'primary' : 'info'">{{ $r->employee->is_fulltime ? 'Fulltime' : 'Parttime' }}</x-filament::badge></td>
                            <td><x-filament::badge :color="$r->isLeave() ? 'danger' : 'gray'">{{ ucfirst($r->label()) }}</x-filament::badge></td>
                            <td>{{ $scheduledIds->has($r->employee_id) ? '✅ Sudah terjadwal' : '⚪ Belum terjadwal' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    @if ($scheduleSlots->isEmpty())
        <x-filament::empty-state icon="heroicon-o-calendar" heading="Belum ada jadwal untuk tanggal ini"
            description="Jalankan Generate Jadwal untuk bulan ini terlebih dahulu." />
    @else
        <form wire:submit="save">
            @error('assignments')
                <x-filament::callout color="danger" icon="heroicon-o-exclamation-triangle" :heading="$message" style="margin-bottom:1rem" />
            @enderror
            <x-filament::section>
                <table class="fi-ta-table" style="width:100%">
                    <thead>
                        <tr><th style="text-align:left">Outlet</th>@if ($scheduleSlots->whereNotNull('station_id')->isNotEmpty())<th style="text-align:left">Stasiun</th>@endif<th style="text-align:left">Shift</th><th style="text-align:left">Jam</th><th style="text-align:left">Karyawan</th><th style="text-align:left">Lembur sebelum</th><th style="text-align:left">Lembur sesudah</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($scheduleSlots as $slot)
                            @php($shift = $slot->outletShift)
                            <tr wire:key="slot-{{ $slot->id }}">
                                <td>{{ $slot->outlet->name }}</td>
                                @if ($scheduleSlots->whereNotNull('station_id')->isNotEmpty())<td>{{ $slot->station?->name ?? '—' }}</td>@endif
                                <td>{{ $shift->label }}</td>
                                <td>{{ $shift->startsAt() }}–{{ $shift->endsAt() }}</td>
                                <td style="min-width:16rem">
                                    <x-filament::input.wrapper>
                                        <x-filament::input.select wire:model="assignments.{{ $slot->id }}">
                                            <option value="">— Kosong —</option>
                                            @foreach ($candidatesFor($slot) as $e)
                                                @php($req = $requests->get($e->id))
                                                <option value="{{ $e->id }}">
                                                    {{ $e->code }}{{ $e->is_fulltime ? ' (FT)' : '' }}{{ $slot->station_id && $e->station_id !== $slot->station_id ? ' · '.($e->station?->name ?? 'tanpa stasiun') : '' }}{{ $req?->isLeave() ? ' [LIBUR]' : ($req ? ' [REQ: '.$req->label().']' : '') }}
                                                </option>
                                            @endforeach
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                </td>
                                @foreach (['before', 'after'] as $when)
                                    <td>
                                        <x-filament::input.wrapper>
                                            <x-filament::input.select wire:model="overtime.{{ $slot->id }}.{{ $when }}" aria-label="Lembur {{ $when === 'before' ? 'sebelum' : 'sesudah' }} shift">
                                                @foreach (\App\Filament\Pages\EditScheduleDay::OVERTIME_OPTIONS as $minutes => $label)
                                                    <option value="{{ $minutes }}">{{ $label }}</option>
                                                @endforeach
                                            </x-filament::input.select>
                                        </x-filament::input.wrapper>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-filament::section>

            <div style="margin-top:1rem">
                <x-filament::button type="submit" icon="heroicon-o-check">Simpan perubahan</x-filament::button>
            </div>
        </form>
    @endif
</x-filament-panels::page>

<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex; flex-wrap:wrap; gap:.75rem; align-items:end">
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
            @unless ($roster)
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="outletId" aria-label="Outlet">
                    <option value="">Semua outlet</option>
                    @foreach ($outlets as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            @endunless
            <x-filament::input.wrapper>
                <x-filament::input type="date" wire:model.live="dateFrom" aria-label="Dari tanggal" />
            </x-filament::input.wrapper>
            <x-filament::input.wrapper>
                <x-filament::input type="date" wire:model.live="dateTo" aria-label="Sampai tanggal" />
            </x-filament::input.wrapper>
        </div>

        <div style="display:flex; flex-wrap:wrap; gap:.5rem; margin-top:.75rem">
            <x-filament::button size="xs" :color="$dateFrom || $dateTo ? 'gray' : 'primary'" wire:click="applyPreset(null, null)">Seluruh bulan</x-filament::button>
            @foreach ($presets as $p)
                <x-filament::button size="xs" :color="$dateFrom === $p['from'] && $dateTo === $p['to'] ? 'primary' : 'gray'"
                    wire:click="applyPreset('{{ $p['from'] }}', '{{ $p['to'] }}')">{{ $p['label'] }}</x-filament::button>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::callout :color="match ($visibility->mode) { \App\Enums\VisibilityMode::Full => 'success', \App\Enums\VisibilityMode::Range => 'info', default => 'warning' }"
        icon="heroicon-o-eye">
        <x-slot name="heading">Visibilitas untuk karyawan: {{ $visibility->mode->label() }}</x-slot>
        <x-slot name="description">
            @if ($visibility->mode === \App\Enums\VisibilityMode::Range)
                Karyawan hanya melihat {{ $visibility->date_from?->translatedFormat('d M') }} s/d {{ $visibility->date_to?->translatedFormat('d M Y') }}.
            @elseif ($visibility->mode === \App\Enums\VisibilityMode::Hidden)
                Karyawan melihat pesan "belum dipublikasikan"; jadwal & catatan hanya terlihat di panel.
            @else
                Seluruh bulan terlihat oleh karyawan.
            @endif
            @if ($noteCount)
                · <a href="{{ $notesUrl }}" style="text-decoration:underline">{{ $noteCount }} catatan generate</a> pada periode ini.
            @endif
        </x-slot>
    </x-filament::callout>

    @if (! $grid['hasData'])
        <x-filament::empty-state icon="heroicon-o-table-cells" heading="Belum ada jadwal untuk periode ini"
            description="Jalankan Generate Jadwal untuk bulan ini terlebih dahulu." />
    @elseif ($roster)
        <div wire:key="roster-{{ $gridVersion }}">
        @if ($editable)<p style="font-size:.85rem; opacity:.75">Ketik kode shift langsung di sel (OP, CL, M4+1 = lembur 1 jam sesudah, 1+OP = sebelum; X / kosong = tidak masuk). Tersimpan saat pindah sel atau Enter (Shift+Enter = ke atas).</p>@endif
        <x-schedule-roster :roster="$roster" :editable="$editable" :edit-url="\App\Filament\Pages\EditScheduleDay::canAccess() ? fn (string $date) => \App\Filament\Pages\EditScheduleDay::getUrl(['date' => $date]) : null" />
        </div>
    @else
        <div wire:key="grid-{{ $gridVersion }}">
        @if ($editable)<p style="font-size:.85rem; opacity:.75">Ketik kode karyawan langsung di sel (saran muncul saat mengetik); kosongkan untuk mengosongkan slot. Tersimpan saat pindah sel atau Enter (Shift+Enter = ke atas).</p>@endif
        <x-schedule-grid :grid="$grid" :editable="$editable" :employees="$employeeOptions" :edit-url="\App\Filament\Pages\EditScheduleDay::canAccess() ? fn (string $date) => \App\Filament\Pages\EditScheduleDay::getUrl(['date' => $date]) : null" />
        </div>
    @endif
</x-filament-panels::page>

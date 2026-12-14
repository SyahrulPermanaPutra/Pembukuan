{{-- Bar outlet + bulan (trait OutletMonthScope), opsional pilihan tanggal dari/sampai ($pickDates), meniru laporan XenPOS. CSS polos: panel tanpa theme Tailwind kustom. --}}
<div style="display:flex; flex-direction:column; gap:1rem">
    <style>
        .om-bar { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.75rem; }
        .om-outlet { display:flex; align-items:center; gap:.5rem; min-width:16rem; }
        .om-dates { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; }
        .om-month { display:flex; align-items:center; gap:.5rem; }
        .om-month-label { min-width:9rem; text-align:center; font-weight:600; }
        .om-stats { display:grid; gap:.75rem; grid-template-columns:repeat(auto-fit, minmax(12rem, 1fr)); }
        .om-stat { padding:1rem 1.25rem; border-radius:.75rem; background:#fff; border:1px solid rgb(0 0 0 / .08); }
        .om-stat-label { font-size:.8rem; color:#5B6B61; }
        .om-stat-value { margin-top:.25rem; font-size:1.35rem; font-weight:700; }
        .om-stat-value.is-danger { color:#B3261E; }
        .om-stat-value.is-warning { color:#B45309; }
        .om-stat-value.is-success { color:#1F5C3A; }
        .dark .om-stat { background:rgb(255 255 255 / .05); border-color:rgb(255 255 255 / .1); }
        .dark .om-stat-label { color:rgb(255 255 255 / .6); }
        .dark .om-stat-value.is-danger { color:#f87171; }
        .dark .om-stat-value.is-warning { color:#fbbf24; }
        .dark .om-stat-value.is-success { color:#8fd3a8; }
    </style>

    <div class="om-bar">
        <label class="om-outlet">
            <x-filament::icon icon="heroicon-o-building-storefront" style="width:1.25rem; height:1.25rem; flex:none" />
            <x-filament::input.wrapper style="flex:1">
                <x-filament::input.select wire:model.live="outlet" aria-label="Outlet">
                    <option value="all">Semua outlet</option>
                    @foreach ($outlets as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </label>

        @if ($pickDates ?? false)
            <div class="om-dates">
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live.debounce.500ms="dateFrom" max="{{ today()->toDateString() }}" aria-label="Dari tanggal" />
                </x-filament::input.wrapper>
                <span>s/d</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live.debounce.500ms="dateTo" max="{{ today()->toDateString() }}" aria-label="Sampai tanggal" />
                </x-filament::input.wrapper>
                @if ($hasRange ?? false)
                    <x-filament::button size="sm" color="gray" wire:click="clearDates">Sebulan penuh</x-filament::button>
                @endif
            </div>
        @endif

        <div class="om-month">
            <x-filament::icon-button icon="heroicon-m-chevron-left" color="gray" label="{{ ($hasRange ?? false) ? 'Periode' : 'Bulan' }} sebelumnya" wire:click="shiftMonth(-1)" />
            <span class="om-month-label">{{ $periodLabel }}</span>
            <x-filament::icon-button icon="heroicon-m-chevron-right" color="gray" label="{{ ($hasRange ?? false) ? 'Periode' : 'Bulan' }} berikutnya" wire:click="shiftMonth(1)" :disabled="! $canGoNext" />
        </div>
    </div>

    @if ($stats)
        <div class="om-stats">
            @foreach ($stats as $stat)
                <div class="om-stat">
                    <div class="om-stat-label">{{ $stat['label'] }}</div>
                    <div @class(['om-stat-value', 'is-'.($stat['color'] ?? '') => isset($stat['color'])])>{{ $stat['value'] }}</div>
                </div>
            @endforeach
        </div>
    @endif
</div>

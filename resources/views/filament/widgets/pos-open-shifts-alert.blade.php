<x-filament-widgets::widget>
    <x-filament::section :heading="$total ? 'Shift POS belum ditutup: '.$total : 'Shift POS'"
        :description="$total ? 'Shift di XenPOS yang tertinggal terbuka (31 hari terakhir). Klik outlet untuk menutupnya.' : null"
        :icon="$total ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle'"
        :icon-color="$total ? 'danger' : 'success'">
        <x-slot name="afterHeader">
            <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-path" wire:click="refresh">Cek ulang</x-filament::button>
        </x-slot>

        @if ($error)
            <p style="opacity:.7">Tidak bisa mengecek POS: {{ $error }}</p>
        @elseif ($items === [])
            <p style="opacity:.7">Semua shift POS sudah ditutup.</p>
        @else
            <div style="display:flex; flex-wrap:wrap; gap:.5rem">
                @foreach ($items as $item)
                    <x-filament::button tag="a" :href="$item['url']" color="danger" outlined size="sm">
                        {{ $item['name'] }} · {{ $item['count'] }}
                    </x-filament::button>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>

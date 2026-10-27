<x-filament-panels::page>
    <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(180px, 1fr)); gap:.75rem">
        @foreach ($outlets as $outlet)
            <x-filament::section compact>
                <div style="font-size:.8rem; opacity:.7">{{ $outlet->name }}</div>
                <div style="font-size:1.25rem; font-weight:700; color:{{ $outlet->stock_keepers_count === 0 ? '#dc2626' : ($outlet->stock_keepers_count === 1 ? '#d97706' : 'inherit') }}">
                    {{ $outlet->stock_keepers_count }} penanggung jawab
                </div>
                @if ($outlet->stock_keepers_count === 0)
                    <div style="font-size:.75rem; color:#dc2626">Stok outlet ini belum bisa dicatat dari portal</div>
                @elseif ($outlet->stock_keepers_count === 1)
                    <div style="font-size:.75rem; color:#d97706">Transfer masuk butuh penerima selain pengirim</div>
                @endif
            </x-filament::section>
        @endforeach
    </div>

    {{ $this->table }}
</x-filament-panels::page>

{{-- Topbar panel: lini aktif. >1 lini = dropdown untuk pindah lini (POST panel-line.switch) + link ke halaman pilih lini.
     Tidak tampil di halaman pilih lini itu sendiri. data-line-* = isi layar tunggu (filament.line-switch-overlay). --}}
@if (! request()->routeIs(\App\Filament\Pages\SelectBusinessLine::getRouteName()) && count($lines = \App\Support\PanelLine::options()) > 0)
    @php($currentId = \App\Support\PanelLine::id())
    @if (count($lines) === 1)
        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-building-storefront" tag="span">
            {{ $lines[$currentId] ?? reset($lines) }}
        </x-filament::button>
    @else
        {{-- flip mati: .fi-topbar-ctn ber-overflow clip, jadi flip mengira menu tak muat dan membukanya ke atas layar di zoom tertentu. --}}
        @php($lineModels = \App\Models\BusinessLine::query()->whereKey(array_keys($lines))->get()->keyBy('id'))
        <x-filament::dropdown placement="bottom-end" width="xs" :flip="false">
            <x-slot name="trigger">
                <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-building-storefront"
                    icon-position="before" tooltip="Ganti lini bisnis">
                    {{ $lines[$currentId] ?? '' }} &#9662;
                </x-filament::button>
            </x-slot>

            <x-filament::dropdown.header icon="heroicon-o-arrows-right-left">Pindah lini bisnis</x-filament::dropdown.header>

            <x-filament::dropdown.list>
                @foreach ($lines as $id => $name)
                    <form method="POST" action="{{ route('panel-line.switch') }}" data-line-switch data-line-name="{{ $name }}"
                        data-line-theme="{{ $lineModels[$id]?->theme() }}" data-line-color="{{ $lineModels[$id]?->brandColor() }}">
                        @csrf
                        <input type="hidden" name="line" value="{{ $id }}">
                        <x-filament::dropdown.list.item type="submit" :icon="$id === $currentId ? 'heroicon-m-check' : 'heroicon-o-building-storefront'"
                            :color="$id === $currentId ? 'primary' : 'gray'" :disabled="$id === $currentId">
                            {{ $name }}
                        </x-filament::dropdown.list.item>
                    </form>
                @endforeach
            </x-filament::dropdown.list>

            <x-filament::dropdown.list>
                <x-filament::dropdown.list.item tag="a" :href="\App\Filament\Pages\SelectBusinessLine::getUrl()" icon="heroicon-o-squares-2x2">
                    Lihat semua lini
                </x-filament::dropdown.list.item>
            </x-filament::dropdown.list>
        </x-filament::dropdown>
    @endif
@endif

@if (count($lines = \App\Support\PanelLine::options()) > 0)
    <x-filament::button tag="a" :href="\App\Filament\Pages\SelectBusinessLine::getUrl()" size="sm" color="gray" outlined icon="heroicon-o-building-storefront"
        :tooltip="count($lines) > 1 ? 'Ganti lini bisnis' : null">
        {{ \App\Support\PanelLine::current()->name }}
    </x-filament::button>
@endif

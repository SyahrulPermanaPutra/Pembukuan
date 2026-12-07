<x-filament-panels::page>
    <x-filament::section>
        <p style="margin-bottom:1rem; font-size:.875rem; opacity:.75">
            Data karyawan, outlet, pembukuan, absensi, jadwal, gaji, dan stok yang tampil di panel hanya dari lini yang dipilih.
            Ganti lini kapan saja lewat tombol lini di bagian atas.
        </p>
        <div style="display:flex; flex-wrap:wrap; gap:.75rem">
            @foreach ($lines as $id => $name)
                <x-filament::button wire:click="choose({{ $id }})" size="lg" :color="$currentId === $id ? 'primary' : 'gray'" :outlined="$currentId !== $id">
                    {{ $name }}
                </x-filament::button>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>

<x-filament-panels::page>
    <x-filament::section heading="Ringkasan tim"
        description="Penempatan memprioritaskan tim utama → tim sekunder → tim lain. Perubahan berlaku setelah Generate Jadwal berikutnya.">
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(14rem, 1fr)); gap:.75rem">
            @foreach ($teams as $team)
                <x-filament::card>
                    <div style="font-weight:600">{{ $team['outlet']->shortName() }}</div>
                    <div style="font-size:.85rem; opacity:.75; margin:.25rem 0">
                        PIC stok: {{ $team['pics']->pluck('code')->implode(', ') ?: 'belum ditunjuk' }}
                    </div>
                    <div style="display:flex; flex-wrap:wrap; gap:.25rem">
                        @forelse ($team['members'] as $m)
                            <x-filament::badge>{{ $m->code }}</x-filament::badge>
                        @empty
                            <em style="opacity:.6; font-size:.85rem">kosong</em>
                        @endforelse
                    </div>
                </x-filament::card>
            @endforeach
        </div>

        @if ($unmapped->isNotEmpty())
            <div style="margin-top:1rem; display:flex; flex-wrap:wrap; gap:.25rem; align-items:center">
                <strong style="margin-right:.25rem">Belum dipetakan (tidak akan dijadwalkan):</strong>
                @foreach ($unmapped as $u)
                    <x-filament::badge color="danger">{{ $u->code }}</x-filament::badge>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
